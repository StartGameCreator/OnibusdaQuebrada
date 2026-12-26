<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\PaymentEvent;
use App\Domains\Delivery\Payments\DlMercadoPago;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Marcenaria\Payments\MpSignature;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Cobrança, aviso, conferência e devolução. O pedido só é considerado pago depois de consultar o Mercado Pago com a
 * conta da loja e bater referência, conta recebedora, valor e moeda.
 */
class PaymentService
{
    public function __construct(private readonly DlMercadoPago $mp, private readonly OrderService $orders) {}

    /** Abre (ou reabre) o checkout do pedido. Uma cobrança por pedido: tocar de novo devolve o mesmo link. */
    public function checkout(Order $o, ?string $email): Payment
    {
        return Cache::lock("dl:pay:{$o->id}", 40)->block(25, function () use ($o, $email) {
            $o->refresh();
            if (! in_array($o->status, OrderFlow::UNPAID, true) || $o->pay_method !== 'online') {
                throw new TrackingException('not_payable', 'Este pedido não está aguardando pagamento.', 409);
            }
            if ($o->expires_at->isPast()) {
                throw new TrackingException('pay_expired', 'O prazo para pagar este pedido acabou. Faça um novo pedido.', 409);
            }
            $a = $this->mp->account($o->store_id);
            if (! $a || ! $this->mp->checkoutEnabled()) {
                throw new TrackingException('mp_unavailable', 'O pagamento pelo site está fora do ar nesta loja. Cancele e escolha pagar na entrega.', 422);
            }
            $p = Payment::where('order_id', $o->id)->whereIn('status', ['created', 'pending', 'rejected'])->latest('id')->first();
            // A loja trocou de conta com o pedido aberto: cobrança nova, na conta certa
            if (! $p || $p->mp_user_id !== $a->mp_user_id) {
                $net = $o->commission_cents - $o->discount_platform_cents;
                $p = Payment::create(['order_id' => $o->id, 'store_id' => $o->store_id, 'mp_user_id' => $a->mp_user_id, 'amount_cents' => $o->total_cents, 'fee_cents' => DlSettings::commissionMode() === 'split' ? max(0, min($net, $o->total_cents)) : 0, 'idempotency_key' => (string) Str::uuid()]);
            }
            if (! $p->checkout_url) {
                $r = $this->mp->preference($a, $o, $p, $email);
                $p->update(['preference_id' => $r['id'], 'checkout_url' => $r['url']]);
            }

            return $p;
        });
    }

    // ------------------------------------------------------------------ avisos do Mercado Pago

    /** @return string processed | ignored | duplicate | invalid_signature | error */
    public function webhook(array $headers, array $query, array $body): string
    {
        $requestId = mb_substr((string) ($headers['x-request-id'] ?? ''), 0, 100);
        // PHP troca o ponto do nome do parâmetro por sublinhado
        $dataId = (string) ($query['data.id'] ?? $query['data_id'] ?? $body['data']['id'] ?? '');
        $topic = mb_substr((string) ($query['type'] ?? $body['type'] ?? $query['topic'] ?? ''), 0, 40);
        if ($requestId === '' || ! MpSignature::verify($headers['x-signature'] ?? null, $requestId, $dataId, (string) config('services.mercadopago.webhook_secret'))) {
            return 'invalid_signature';
        }
        if (PaymentEvent::where('request_id', $requestId)->exists()) {
            return 'duplicate';
        }
        $log = fn (string $result, ?Payment $p = null, ?string $status = null) => PaymentEvent::create(['payment_id' => $p?->id, 'source' => 'webhook', 'request_id' => $result === 'error' ? null : $requestId, 'topic' => $topic, 'data_id' => mb_substr($dataId, 0, 60), 'mp_status' => $status, 'result' => $result, 'created_at' => now()]);
        $user = (string) ($body['user_id'] ?? '');
        $account = $user !== '' ? PaymentAccount::where('mp_user_id', $user)->where('status', 'connected')->first() : null;
        if ($topic === 'mp-connect') {
            // O vendedor tirou a autorização no próprio Mercado Pago
            if (str_contains((string) ($body['action'] ?? ''), 'deauthorized') && $user !== '') {
                PaymentAccount::where('mp_user_id', $user)->update(['status' => 'disconnected', 'access_token' => null, 'refresh_token' => null]);
            }
            $log('processed');

            return 'processed';
        }
        $chargeback = str_contains($topic, 'chargeback');
        if (! $account || $dataId === '' || ($topic !== 'payment' && ! $chargeback)) {
            $log('ignored');

            return 'ignored';
        }
        try {
            [$p, $status] = [null, null];
            foreach ($chargeback ? $this->mp->chargebackPayments($account, $dataId) : [$dataId] as $id) {
                $data = $this->mp->payment($account, $id);
                [$p, $status] = [$this->apply($data), (string) ($data['status'] ?? '')];
            }
            $log('processed', $p, $status);
        } catch (Throwable $e) {
            Log::warning('delivery.webhook_failed', ['request_id' => $requestId, 'error' => $e->getMessage()]);
            $log('error');

            return 'error';     // responde 500: o Mercado Pago manda de novo
        }

        return 'processed';
    }

    /** Aplica o que o Mercado Pago respondeu. Pode rodar quantas vezes for: o resultado é o mesmo. */
    public function apply(array $mp): ?Payment
    {
        $p = Payment::where('idempotency_key', (string) ($mp['external_reference'] ?? '-'))->first();
        if (! $p) {
            return null;
        }
        $status = (string) ($mp['status'] ?? '');
        $id = (string) ($mp['id'] ?? '');
        $before = $p->status;
        $p = DB::transaction(function () use ($p, $mp, $status, $id) {
            $p = Payment::lockForUpdate()->find($p->id);
            $p->checked_at = now();
            $final = in_array($p->status, ['approved', 'refunding', 'refunded', 'chargeback'], true);
            // Depois de aprovado, só o mesmo pagamento pode mudar a situação
            if ($final && $p->mp_payment_id !== $id) {
                if ($status === 'approved') {
                    $p->last_error = "Segundo pagamento aprovado ({$id}): devolver pelo painel do Mercado Pago.";
                    Log::error('delivery.double_payment', ['payment' => $p->id, 'mp' => $id]);
                }
                $p->save();

                return $p;
            }
            if (in_array($status, ['approved', 'refunded', 'charged_back'], true)) {
                $cents = (int) round(((float) ($mp['transaction_amount'] ?? 0)) * 100);
                $collector = (string) ($mp['collector_id'] ?? $mp['collector']['id'] ?? '');
                if ($cents !== $p->amount_cents || ($mp['currency_id'] ?? '') !== 'BRL' || $collector !== $p->mp_user_id) {
                    $p->last_error = 'Valor, moeda ou conta recebedora diferente da cobrança.';
                    $p->save();
                    Log::error('delivery.payment_mismatch', ['payment' => $p->id, 'mp' => $id]);

                    return $p;
                }
            }
            $p->mp_payment_id = $id;
            $p->mp_method = mb_substr((string) ($mp['payment_method_id'] ?? ''), 0, 40) ?: $p->mp_method;
            if ($status === 'approved' && ! $final) {
                $p->fill(['status' => 'approved', 'approved_at' => now(), 'last_error' => null]);
            } elseif ($status === 'refunded') {
                $p->fill(['status' => 'refunded', 'refunded_at' => $p->refunded_at ?? now(), 'last_error' => null]);
            } elseif ($status === 'charged_back') {
                $p->status = 'chargeback';
            } elseif (! $final && in_array($status, ['pending', 'in_process', 'authorized'], true)) {
                $p->status = 'pending';
            } elseif (! $final && in_array($status, ['rejected', 'cancelled'], true)) {
                $p->status = $status;
            }
            $p->save();

            return $p;
        });
        $this->follow($p, $before);

        return $p;
    }

    /** Leva o pedido para onde o pagamento mandou. */
    private function follow(Payment $p, string $before): void
    {
        $o = $p->order->refresh();
        if ($p->status === 'approved') {
            if (in_array($o->status, OrderFlow::UNPAID, true)) {
                $this->orders->move($o, 'payment_approved', 'payment', null, null, ['pay_status' => 'approved']);
            } elseif ($o->status === 'cancelled' && $before !== 'approved') {
                // Pagou depois de o pedido expirar: o dinheiro volta
                $o->update(['pay_status' => 'approved']);
                $this->orders->move($o, 'refund_requested', 'system', null, 'Pagamento chegou depois do cancelamento');
                $this->refund($o->refresh(), 'pagamento fora do prazo');
            }
        } elseif ($p->status === 'pending' && $o->status === 'awaiting_payment') {
            $this->orders->move($o, 'payment_pending', 'payment', null, null, ['pay_status' => 'pending']);
        } elseif ($p->status === 'refunded') {
            // Devolução feita direto no Mercado Pago também conta
            if (in_array($o->status, ['delivered', 'cancelled'], true) && $o->pay_status === 'approved') {
                $this->orders->move($o, 'refund_requested', $o->status === 'cancelled' ? 'system' : 'store', null, 'Devolvido pelo Mercado Pago');
                $o->refresh();
            }
            if ($o->status === 'refund_requested') {
                $this->orders->move($o, 'refunded', 'payment');
            } elseif ($o->pay_status !== 'refunded') {
                $o->update(['pay_status' => 'refunded']);
            }
        } elseif ($p->status === 'chargeback') {
            $o->update(['pay_status' => 'chargeback']);
        }
    }

    // ------------------------------------------------------------------ devolução e conciliação

    /** Devolve o valor total pela conta da loja. Só vira "devolvido" quando o Mercado Pago confirma. */
    public function refund(Order $o, string $reason): bool
    {
        $p = Payment::where('order_id', $o->id)->whereIn('status', ['approved', 'refunding'])->latest('id')->first();
        $a = $p ? PaymentAccount::where('store_id', $p->store_id)->where('mp_user_id', $p->mp_user_id)->where('status', 'connected')->first() : null;
        if (! $p || ! $a) {
            $p?->update(['last_error' => 'A conta do Mercado Pago que recebeu este pedido não está mais ligada. Devolva pelo painel do Mercado Pago.']);

            return false;
        }
        $p->update(['status' => 'refunding', 'refund_reason' => mb_substr($reason, 0, 200)]);
        $o->update(['pay_status' => 'refunding']);
        try {
            $this->mp->refund($a, (string) $p->mp_payment_id, "refund-{$p->idempotency_key}");
            $data = $this->mp->payment($a, (string) $p->mp_payment_id);
            $this->apply($data);
            PaymentEvent::create(['payment_id' => $p->id, 'source' => 'refund', 'topic' => 'refund', 'data_id' => $p->mp_payment_id, 'mp_status' => (string) ($data['status'] ?? ''), 'result' => 'processed', 'created_at' => now()]);
        } catch (TrackingException $e) {
            $p->update(['last_error' => mb_substr($e->getMessage(), 0, 200)]);
            PaymentEvent::create(['payment_id' => $p->id, 'source' => 'refund', 'topic' => 'refund', 'data_id' => $p->mp_payment_id, 'result' => 'error', 'created_at' => now()]);

            return false;
        }

        return $p->refresh()->status === 'refunded';
    }

    /** Pergunta ao Mercado Pago sobre uma cobrança (o aviso pode ter se perdido). */
    public function check(Payment $p): void
    {
        $a = PaymentAccount::where('store_id', $p->store_id)->where('mp_user_id', $p->mp_user_id)->where('status', 'connected')->first();
        if (! $a) {
            return;
        }
        $rows = $p->mp_payment_id && $p->status !== 'rejected' ? [$this->mp->payment($a, $p->mp_payment_id)] : $this->mp->search($a, $p->idempotency_key);
        // Aprovado primeiro: a pessoa pode ter tentado um cartão recusado antes
        usort($rows, fn ($x, $y) => (($y['status'] ?? '') === 'approved') <=> (($x['status'] ?? '') === 'approved'));
        $p->update(['checked_at' => now()]);
        $rows && $this->apply($rows[0]);
        PaymentEvent::create(['payment_id' => $p->id, 'source' => 'reconcile', 'topic' => 'payment', 'data_id' => $rows[0]['id'] ?? null, 'mp_status' => $rows[0]['status'] ?? null, 'result' => $rows ? 'processed' : 'not_found', 'created_at' => now()]);
    }

    /** Rotina: confere cobranças abertas, repete devoluções pendentes e cancela o que passou do prazo. */
    public function reconcile(): void
    {
        if ($this->mp->checkoutEnabled()) {
            $due = Payment::where(fn ($q) => $q->whereNull('checked_at')->orWhere('checked_at', '<', now()->subMinutes(5)))->whereNotNull('preference_id')
                ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['created', 'pending', 'rejected'])->where('created_at', '>', now()->subDays(2))->where('created_at', '<', now()->subMinutes(2)))->orWhere('status', 'refunding'))->orderBy('checked_at')->limit(100)->get();
            foreach ($due as $p) {
                try {
                    $p->status === 'refunding' ? $this->refund($p->order, $p->refund_reason ?? 'nova tentativa') : $this->check($p);
                } catch (Throwable $e) {
                    Log::warning('delivery.reconcile_failed', ['payment' => $p->id, 'error' => $e->getMessage()]);
                }
                $p->update(['checked_at' => now()]);
            }
        }
        foreach (Order::whereIn('status', OrderFlow::UNPAID)->where('expires_at', '<', now()->subMinutes(2))->limit(200)->get() as $o) {
            try {
                $this->orders->move($o, 'cancelled', 'system', null, 'O pagamento não foi concluído no prazo.');
            } catch (TrackingException) {
                // aprovado no mesmo instante
            }
        }
    }
}
