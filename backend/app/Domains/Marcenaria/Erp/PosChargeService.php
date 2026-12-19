<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\CashRegister;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\PosCharge;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Payments\MercadoPagoMarketplace;
use App\Domains\Marcenaria\Payments\MpOrders;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Cobranças do PDV no Mercado Pago (ADR-075): Pix por QR na tela e maquininha Point em modo PDV, pela API de Orders,
 * com a conta OAuth da PRÓPRIA marcenaria. A cobrança só vira "aprovada" pela notificação (tópico order) ou pela
 * consulta à API conferindo referência e valor — nunca por comprovante, foto ou retorno do aparelho.
 */
class PosChargeService
{
    public function __construct(private readonly MercadoPagoMarketplace $mp, private readonly AuditLogger $audit) {}

    public function account(int $workshopId): ?PaymentAccount
    {
        return PaymentAccount::where('workshop_id', $workshopId)->where('provider', 'mercadopago')->where('status', 'connected')->first();
    }

    /** O que o PDV pode oferecer agora (vai no catálogo do aparelho). */
    public function availability(int $workshopId): array
    {
        $enabled = $this->mp->posEnabled() && $this->account($workshopId) !== null;

        return ['enabled' => $enabled, 'pix' => $enabled, 'point_registers' => $enabled
            ? CashRegister::where('workshop_id', $workshopId)->whereNotNull('mp_terminal_id')->pluck('id')->map(fn ($x) => (int) $x)->values()->all() : []];
    }

    private function require(int $workshopId): PaymentAccount
    {
        if (! $this->mp->posEnabled()) {
            throw new TrackingException('mp_pos_disabled', 'Pix e maquininha do Mercado Pago ainda não foram ligados na plataforma.', 422);
        }

        return $this->account($workshopId) ?? throw new TrackingException('mp_not_connected', 'Conecte a conta Mercado Pago da marcenaria em Plano › Recebimentos.', 422);
    }

    public function create(WorkshopMember $m, array $d): PosCharge
    {
        $a = $this->require($m->workshop_id);
        $reg = CashRegister::where('workshop_id', $m->workshop_id)->findOrFail((int) $d['register_id']);
        if ($d['method'] === 'point' && ! $reg->mp_terminal_id) {
            throw new TrackingException('no_terminal', 'Este caixa não tem maquininha Point configurada.', 422);
        }
        if ($d['method'] === 'pix_mp' && empty($d['payer_email'])) {
            throw new TrackingException('payer_email_required', 'O Mercado Pago pede o e-mail de quem paga o Pix.', 422);
        }
        // uma cobrança pendente por venda e forma: evita duas cobranças abertas para o mesmo valor
        $open = PosCharge::where('workshop_id', $m->workshop_id)->where('sale_client_uuid', $d['sale_client_uuid'])->where('method', $d['method'])->whereIn('status', ['pending', 'needs_check'])->first();
        if ($open) {
            throw new TrackingException('charge_open', 'Já existe uma cobrança aberta desta forma para esta venda. Cancele-a ou aguarde.', 422);
        }
        $c = PosCharge::create(['workshop_id' => $m->workshop_id, 'sale_client_uuid' => $d['sale_client_uuid'], 'register_id' => $reg->id, 'method' => $d['method'],
            'amount_cents' => (int) $d['amount_cents'], 'status' => 'pending', 'external_reference' => 'tmp-'.Str::uuid(), 'idempotency_key' => (string) Str::uuid(),
            'terminal_id' => $d['method'] === 'point' ? $reg->mp_terminal_id : null, 'created_by' => $m->user_id]);
        $c->update(['external_reference' => MpOrders::reference($c->id, Str::random(10))]);
        $body = $d['method'] === 'point'
            ? MpOrders::pointBody($c->external_reference, $c->amount_cents, (string) $reg->mp_terminal_id, $d['card_type'] ?? null, (bool) ($d['print_on_terminal'] ?? false), 'Venda de balcão')
            : MpOrders::pixBody($c->external_reference, $c->amount_cents, (string) $d['payer_email'], 30);
        try {
            $order = $this->mp->createOrder($a, $body, $c->idempotency_key);
        } catch (TrackingException $e) {
            $c->update(['status' => 'failed', 'status_detail' => mb_substr($e->getMessage(), 0, 40)]);
            throw $e;
        }
        $c->update(['mp_order_id' => (string) ($order['id'] ?? ''), 'last_checked_at' => now()] + ($d['method'] === 'pix_mp' ? MpOrders::pixData($order) : []));
        $this->apply($c, $order);
        $this->audit->log('marcenaria.pos_charge_created', $c, ['method' => $c->method, 'amount_cents' => $c->amount_cents], $m->user_id);

        return $c->refresh();
    }

    /** Aplica o estado da order. Divergência de valor ou referência nunca aprova: fica registrada para conferência. */
    public function apply(PosCharge $c, array $order): void
    {
        $st = MpOrders::state($order, (int) $c->amount_cents, $c->external_reference, $c->method);
        if ($st['status'] === 'error') {
            $c->update(['status_detail' => 'divergente', 'last_checked_at' => now()]);
            Log::warning('marcenaria.pos_charge_mismatch', ['charge' => $c->id, 'error' => $st['error']]);

            return;
        }
        if (in_array($c->status, ['refunded'], true) && $st['status'] !== 'refunded') {
            return; // estado final local
        }
        $c->update(['status' => $st['status'], 'status_detail' => $st['detail'] ? mb_substr((string) $st['detail'], 0, 40) : null, 'mp_payment_id' => $st['payment_id'] ?? $c->mp_payment_id,
            'last_checked_at' => now(), 'approved_at' => $st['status'] === 'approved' ? ($c->approved_at ?? now()) : $c->approved_at,
            'refunded_at' => $st['status'] === 'refunded' ? ($c->refunded_at ?? now()) : $c->refunded_at]);
    }

    /** Consulta manual (botão "conferir agora"): a documentação desaconselha consulta repetida, então no máximo a cada 10 s. */
    public function refresh(WorkshopMember $m, int $id): PosCharge
    {
        $c = PosCharge::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($c->mp_order_id && in_array($c->status, ['pending', 'needs_check'], true) && (! $c->last_checked_at || $c->last_checked_at->lt(now()->subSeconds(10)))) {
            $this->apply($c, $this->mp->order($this->require($m->workshop_id), $c->mp_order_id));
        }

        return $c->refresh();
    }

    /** Cancela cobrança pendente; se já foi paga e não entrou em venda, estorna. */
    public function cancel(WorkshopMember $m, int $id): PosCharge
    {
        $c = PosCharge::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $a = $this->require($m->workshop_id);
        if ($c->sale_id) {
            throw new TrackingException('charge_in_sale', 'Esta cobrança já está numa venda. Cancele a venda.', 422);
        }
        if ($c->status === 'approved') {
            $this->mp->refundOrder($a, (string) $c->mp_order_id, (string) Str::uuid());
            $c->update(['status' => 'refunded', 'refunded_at' => now()]);
        } elseif (in_array($c->status, ['pending', 'needs_check'], true) && $c->mp_order_id) {
            $this->mp->cancelOrder($a, $c->mp_order_id, (string) Str::uuid(), $c->method === 'point' && $c->status_detail === 'at_terminal');
            $this->apply($c, $this->mp->order($a, $c->mp_order_id)); // estado confirmado pela consulta
            if ($c->refresh()->status === 'pending') { // Point no terminal: cancelamento pedido, confirma pela notificação
                $c->update(['status_detail' => 'cancellation_requested']);
            }
        }
        $this->audit->log('marcenaria.pos_charge_cancelled', $c, ['status' => $c->status], $m->user_id);

        return $c->refresh();
    }

    /** Estorno de cobrança usada numa venda cancelada. */
    public function refundForSale(PosCharge $c): void
    {
        if ($c->status !== 'approved') {
            return;
        }
        $a = $this->account($c->workshop_id) ?? throw new TrackingException('mp_not_connected', 'A conta Mercado Pago foi desconectada: estorne pelo painel do Mercado Pago e cancele de novo.', 422);
        $this->mp->refundOrder($a, (string) $c->mp_order_id, (string) Str::uuid());
        $c->update(['status' => 'refunded', 'refunded_at' => now()]);
    }

    /** Notificação do tópico "order" (assinatura já validada): consulta a API e aplica. Devolve false se não é cobrança do PDV. */
    public function fromNotification(string $orderId): bool
    {
        $c = PosCharge::where('mp_order_id', $orderId)->first();
        if (! $c) {
            return false;
        }
        $a = $this->account($c->workshop_id) ?? throw new TrackingException('unknown_seller', 'Conta Mercado Pago da marcenaria não conectada.', 422);
        $this->apply($c, $this->mp->order($a, $orderId));

        return true;
    }

    public function toArray(PosCharge $c): array
    {
        return ['id' => $c->id, 'method' => $c->method, 'amount_cents' => (int) $c->amount_cents, 'status' => $c->status, 'status_detail' => $c->status_detail,
            'qr_code' => $c->status === 'pending' ? $c->qr_code : null, 'qr_code_base64' => $c->status === 'pending' ? $c->qr_code_base64 : null,
            'ticket_url' => $c->status === 'pending' ? $c->ticket_url : null, 'sale_id' => $c->sale_id, 'created_at' => $c->created_at?->toIso8601String(), 'approved_at' => $c->approved_at?->toIso8601String()];
    }
}
