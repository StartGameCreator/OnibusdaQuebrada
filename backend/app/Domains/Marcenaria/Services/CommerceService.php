<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Engine\QuoteCalculator;
use App\Domains\Marcenaria\Erp\AutomationService;
use App\Domains\Marcenaria\Erp\PosChargeService;
use App\Domains\Marcenaria\Erp\ProposalService;
use App\Domains\Marcenaria\Models\Commission;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\DigitalProduct;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PaymentAccount;
use App\Domains\Marcenaria\Models\PaymentWebhook;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\QuoteItem;
use App\Domains\Marcenaria\Models\Refund;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Payments\MercadoPagoMarketplace;
use App\Domains\Marcenaria\Payments\MpSignature;
use App\Domains\Marcenaria\Payments\PlatformCheckout;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Fase 4 (ADR-066): orçamento → aceite → pedido → pagamento (Mercado Pago marketplace) → produção → conclusão.
 * Valores comerciais vêm do banco (PlatformSettings, catálogo da marcenaria); pagamento aprovado só pelo webhook
 * validado + consulta à API; estado do projeto acompanha o do pedido.
 */
class CommerceService
{
    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PlatformSettings $settings,
        private readonly ProductionService $production,
        private readonly MercadoPagoMarketplace $mp,
        private readonly McNotifier $notify,
        private readonly OperationsService $ops,
    ) {}

    // ------------------------------------------------------------------ orçamento

    /** Calcula sem gravar (prévia do editor). */
    public function preview(Project $p, array $d): array
    {
        [$materials, $bom] = $this->materials($p, $d['commercial_mode']);

        // taxa da plataforma já acumulada no projeto (só existe se a equipe ligar cobrança do cliente) — informada à parte
        return (new QuoteCalculator)->calculate($materials, $d['services'] ?? [], $this->params($d)) + ['bom_note' => $bom['note'] ?? null,
            'platform_fee_cents' => app(ChargeService::class)->pendingForProject($p)['cents']];
    }

    private function params(array $d): array
    {
        return ['overhead_bp' => (int) ($d['overhead_bp'] ?? 0), 'margin_bp' => (int) ($d['margin_bp'] ?? 0), 'discount_cents' => (int) ($d['discount_cents'] ?? 0),
            'tax_bp' => (int) ($d['tax_bp'] ?? 0), 'commission_bp' => (int) $this->settings->int('commission_bp'), 'commission_min_cents' => (int) $this->settings->int('commission_min_cents')];
    }

    /** Materiais pela lista de materiais (só modo "móvel" e "kit"; "só projeto" não tem material). */
    private function materials(Project $p, string $mode): array
    {
        if ($mode === 'project_only') {
            return [[], ['note' => null, 'lines' => []]];
        }
        $bom = $this->production->bom($p);
        $kind = ['sheet' => 'sheet', 'edge' => 'edge', 'hardware' => 'hardware'];

        return [array_map(fn ($l) => ['kind' => $kind[$l['type']] ?? 'material', 'description' => $l['name'], 'quantity' => $l['quantity'], 'unit' => $l['unit'],
            'total_cents' => $l['total_cents']], $bom['lines']), $bom];
    }

    public function createQuote(Project $p, User $by, array $d): Quote
    {
        if (! $p->currentVersion || ! ($p->currentVersion->snapshot['result']['ok'] ?? false)) {
            throw new TrackingException('not_generated', 'Gere o projeto sem erros antes do orçamento.', 422);
        }
        [$materials, $bom] = $this->materials($p, $d['commercial_mode']);
        $params = $this->params($d);
        $calc = (new QuoteCalculator)->calculate($materials, $d['services'] ?? [], $params);
        if (! $calc['ok']) {
            throw new TrackingException('quote_invalid', implode(' ', array_column($calc['errors'], 'message')) ?: 'Orçamento sem valor.', 422);
        }

        return DB::transaction(function () use ($p, $by, $d, $calc, $params, $bom) {
            $number = 'ORC-'.substr($p->code, 3);
            // PostgreSQL não aceita FOR UPDATE junto com agregação (max): trava a linha do projeto e só depois lê a maior versão
            $p->newQuery()->whereKey($p->getKey())->lockForUpdate()->first();
            $version = (int) Quote::where('project_id', $p->id)->max('version') + 1;
            $t = $calc['totals'];
            // segundo nível (ADR-070): serviços da plataforma que a equipe decidiu cobrar do cliente entram aqui,
            // somados à comissão (vão para a plataforma no split); a marcenaria recebe o mesmo de antes
            $fees = app(ChargeService::class)->pendingForProject($p);
            if ($fees['cents'] > 0) {
                $t['total_cents'] += $fees['cents'];
                $t['commission_cents'] += $fees['cents'];
                $t['platform_fee_cents'] = $fees['cents'];
            }
            $q = Quote::create(['workshop_id' => $p->workshop_id, 'project_id' => $p->id, 'project_version_id' => $p->current_version_id, 'number' => $number, 'version' => $version,
                'commercial_mode' => $d['commercial_mode'], 'status' => 'draft', 'valid_until' => now()->addDays($this->validityDays())->toDateString(),
                'subtotal_cents' => $t['subtotal_cents'], 'discount_cents' => $t['discount_cents'], 'tax_cents' => $t['tax_cents'], 'fees_cents' => 0,
                'commission_cents' => $t['commission_cents'], 'total_cents' => $t['total_cents'], 'notes' => $d['notes'] ?? null, 'created_by_user_id' => $by->id,
                'price_snapshot' => ['params' => $params, 'services' => $d['services'] ?? [], 'bom' => $bom['lines'] ?? [], 'plan' => $bom['plan'] ?? null,
                    'totals' => $t, 'engine_hash' => $p->currentVersion->geometry_hash, 'computed_at' => now()->toIso8601String(), 'platform_fee_event_ids' => $fees['ids']]]);
            foreach ($calc['items'] as $i) {
                QuoteItem::create(['quote_id' => $q->id, 'kind' => mb_substr($i['kind'], 0, 12), 'description' => $i['description'], 'quantity' => $i['quantity'], 'unit' => $i['unit'],
                    'unit_price_cents' => $i['unit_price_cents'], 'total_cents' => $i['total_cents'], 'position' => $i['position']]);
            }
            if ($fees['cents'] > 0) {
                QuoteItem::create(['quote_id' => $q->id, 'kind' => 'platform', 'description' => 'Serviços da plataforma Marceneiros da Quebrada', 'quantity' => 1, 'unit' => 'un',
                    'unit_price_cents' => $fees['cents'], 'total_cents' => $fees['cents'], 'position' => 999]);
            }
            $this->audit->log('marcenaria.quote_created', $q, ['total' => $q->total_cents], $by->id);

            return $q;
        });
    }

    private function validityDays(): int
    {
        // validade é prazo, não valor comercial: sem regra no banco, 15 dias
        return $this->settings->int('quote_validity_days') ?: 15;
    }

    public function sendQuote(Quote $q, User $by): Quote
    {
        $p = $q->project;
        if ($q->status !== 'draft') {
            throw new TrackingException('quote_not_draft', 'Só rascunho pode ser enviado.', 422);
        }
        if ($p->is_preliminary || ! $p->technical_validated_at) {
            throw new TrackingException('not_validated', 'Faça a validação técnica antes de enviar o orçamento ao cliente.', 422);
        }
        if ($q->project_version_id !== $p->current_version_id) {
            throw new TrackingException('quote_outdated', 'O projeto mudou depois deste orçamento. Gere um orçamento novo.', 422);
        }
        DB::transaction(function () use ($q, $p, $by) {
            Quote::where('project_id', $p->id)->whereIn('status', ['sent'])->where('id', '!=', $q->id)->update(['status' => 'superseded']);
            $q->update(['status' => 'sent', 'sent_at' => now(), 'valid_until' => now()->addDays($this->validityDays())->toDateString()]);
            $q->update(['content_hash' => app(ProposalService::class)->contentHash($q->refresh())]); // congela o que o cliente vai aprovar
            $p->update(['status' => 'quote_sent']);
            $this->audit->log('marcenaria.quote_sent', $q, [], $by->id);
        });
        $this->notify->send('mc.quote', ['quote_id' => $q->id, 'project_id' => $p->id, 'workshop_id' => $q->workshop_id, 'total_cents' => $q->total_cents], [$p->customer_user_id]);
        DB::afterCommit(fn () => app(AutomationService::class)->onQuoteSent($q)); // aviso na caixa de entrada (ADR-082)

        return $q;
    }

    public function acceptQuote(Quote $q, User $u, ?string $address): Order
    {
        $p = $q->project;
        if ($p->customer_user_id !== $u->id) {
            throw new TrackingException('not_yours', 'Orçamento não encontrado.', 404);
        }
        if ($q->status !== 'sent' || $q->isExpired()) {
            throw new TrackingException('quote_unavailable', $q->isExpired() ? 'Este orçamento venceu. Peça uma atualização à marcenaria.' : 'Este orçamento não está disponível para aceite.', 422);
        }
        if ($q->project_version_id !== $p->current_version_id) {
            throw new TrackingException('quote_outdated', 'O projeto mudou depois deste orçamento. Peça um orçamento novo.', 422);
        }

        $o = DB::transaction(function () use ($q, $u, $address) {
            app(ProposalService::class)->recordDecision($q, 'approved', ['name' => $u->name, 'via' => 'account', 'user_id' => $u->id]);

            return $this->orderFromQuote($q, $u->id, $address, $u->id);
        });
        $this->notify->send('mc.order', ['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'status' => $o->status], app(WorkshopAccess::class)->notifyIds($o->workshop_id, 'quotes.manage'));

        return $o;
    }

    /**
     * Converte a proposta aceita em pedido (mesmo caminho para o aceite na conta do cliente e pelo link público, ADR-079).
     * Chame dentro de uma transação. Preços e itens vêm da proposta congelada.
     */
    public function orderFromQuote(Quote $q, int $customerUserId, ?string $address, ?int $actorId): Order
    {
        $p = $q->project;
        $q->update(['status' => 'accepted', 'accepted_at' => now(), 'decided_at' => now()]);
        $o = Order::create(['code' => 'PED-'.strtoupper(Str::random(8)), 'workshop_id' => $q->workshop_id, 'customer_user_id' => $customerUserId, 'project_id' => $p->id, 'quote_id' => $q->id,
            'kind' => $q->commercial_mode === 'full' ? 'custom' : $q->commercial_mode, 'status' => 'awaiting_payment', 'subtotal_cents' => $q->subtotal_cents,
            'total_cents' => $q->total_cents, 'commission_cents' => $q->commission_cents, 'currency' => 'BRL', 'delivery_address' => $address]);
        $hidden = 0;
        foreach ($q->items as $i) {
            if (in_array($i->kind, ['overhead', 'margin'], true)) {
                $hidden += $i->total_cents;

                continue;
            }
            OrderItem::create(['order_id' => $o->id, 'kind' => $i->kind, 'description' => $i->description, 'quantity' => $i->quantity, 'unit_price_cents' => max(0, $i->unit_price_cents),
                'total_cents' => max(0, $i->total_cents)]);
        }
        if ($hidden > 0) {
            OrderItem::create(['order_id' => $o->id, 'kind' => 'fee', 'description' => 'Serviços, administração e garantia', 'quantity' => 1, 'unit_price_cents' => $hidden, 'total_cents' => $hidden]);
        }
        app(ProposalService::class)->createStages($q, $o); // cronograma de pagamento por etapa (ADR-079)
        $p->update(['status' => 'awaiting_payment', 'commercial_mode' => $q->commercial_mode]);
        $this->audit->log('marcenaria.quote_accepted', $q, ['order' => $o->code], $actorId);
        DB::afterCommit(fn () => app(AutomationService::class)->onQuoteAccepted($q, $o));

        return $o;
    }

    public function rejectQuote(Quote $q, User $u, ?string $reason): Quote
    {
        if ($q->project->customer_user_id !== $u->id || $q->status !== 'sent') {
            throw new TrackingException('quote_unavailable', 'Este orçamento não está disponível.', 422);
        }
        app(ProposalService::class)->recordDecision($q, 'rejected', ['name' => $u->name, 'via' => 'account', 'user_id' => $u->id, 'message' => $reason]);
        $q->update(['status' => 'rejected', 'notes' => trim(($q->notes ? $q->notes."\n" : '').'Recusado pelo cliente'.($reason ? ': '.mb_substr($reason, 0, 300) : ''))]);
        $q->project->update(['status' => 'awaiting_validation']);
        $this->notify->send('mc.quote_rejected', ['quote_id' => $q->id, 'workshop_id' => $q->workshop_id], app(WorkshopAccess::class)->notifyIds($q->workshop_id, 'quotes.manage'));

        return $q;
    }

    // ------------------------------------------------------------------ pagamento

    public function accountStatus(Workshop $w): array
    {
        $a = PaymentAccount::where('workshop_id', $w->id)->first();

        return ['configured' => $this->mp->configured(), 'checkout_enabled' => $this->mp->checkoutEnabled(), 'status' => $a?->status ?? 'none', 'live_mode' => (bool) $a?->live_mode,
            'mp_user_id' => $a?->mp_user_id, 'connected_at' => $a?->connected_at?->toIso8601String(), 'expires_at' => $a?->expires_at?->toIso8601String(),
            'offline_allowed' => $this->settings->bool('offline_payment_allowed', false)];
    }

    /** Inicia o pagamento: cria o registro com chave de idempotência e a preferência no Mercado Pago. */
    public function checkout(Order $o, User $u): array
    {
        if ($o->customer_user_id !== $u->id) {
            throw new TrackingException('not_yours', 'Pedido não encontrado.', 404);
        }
        if ($o->status !== 'awaiting_payment') {
            throw new TrackingException('not_payable', 'Este pedido não está aguardando pagamento.', 422);
        }
        if (! $this->mp->checkoutEnabled()) {
            throw new TrackingException('checkout_disabled', 'O pagamento pelo site ainda não está ligado. Combine o pagamento direto com a marcenaria.', 422);
        }
        $a = PaymentAccount::where('workshop_id', $o->workshop_id)->first() ?? throw new TrackingException('mp_not_connected', 'Esta marcenaria ainda não recebe pelo site.', 422);
        $p = Payment::create(['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'provider' => 'mercadopago', 'idempotency_key' => (string) Str::uuid(), 'status' => 'pending',
            'amount_cents' => $o->total_cents, 'marketplace_fee_cents' => $o->commission_cents]);
        $pref = $this->mp->preference($a, $o->loadMissing('project'), $p, (string) $u->email);
        $p->update(['preference_id' => $pref['id']]);
        $this->audit->log('marcenaria.checkout_started', $o, ['payment' => $p->id], $u->id);

        return ['url' => $pref['url'], 'payment_id' => $p->id, 'sandbox' => ! $a->live_mode];
    }

    /**
     * Webhook do Mercado Pago. Grava tudo (request_id único: repetida é ignorada), valida a assinatura e só então consulta
     * o pagamento na API com o token da marcenaria dona do pagamento. Confere referência, valor e moeda antes de aprovar.
     */
    public function webhook(array $headers, array $query, array $body): array
    {
        $requestId = (string) ($headers['x-request-id'] ?? '');
        $dataId = (string) ($query['data.id'] ?? $query['data_id'] ?? ($body['data']['id'] ?? ''));
        $topic = (string) ($query['type'] ?? $body['type'] ?? $query['topic'] ?? 'unknown');
        $key = mb_substr($requestId, 0, 80);
        // Só o aviso já resolvido é repetido; o que falhou no meio (processed_at vazio) é tentado de novo
        if ($requestId === '' || PaymentWebhook::where('request_id', $key)->whereNotNull('processed_at')->exists()) {
            return ['status' => 'ignored'];
        }
        $valid = MpSignature::verify($headers['x-signature'] ?? null, $requestId, $dataId, (string) config('services.mercadopago.webhook_secret'));
        $hook = PaymentWebhook::updateOrCreate(['request_id' => $key], ['provider' => 'mercadopago', 'topic' => mb_substr($topic, 0, 30),
            'resource_id' => mb_substr($dataId, 0, 60), 'signature_valid' => $valid, 'payload' => ['query' => $query, 'body' => $body]]);
        if (! $valid) {
            $hook->update(['error' => 'assinatura inválida']);

            return ['status' => 'invalid_signature'];
        }
        if ($topic === 'order' && $dataId !== '') { // PDV: Pix e Point pela API de Orders (ADR-075)
            try {
                $known = app(PosChargeService::class)->fromNotification($dataId);
                $hook->update(['processed_at' => now(), 'error' => $known ? null : 'order sem cobrança do PDV']);

                return ['status' => $known ? 'processed' : 'ignored'];
            } catch (Throwable $e) {
                return $this->webhookFailed($hook, $e);
            }
        }
        if ($topic !== 'payment' || $dataId === '') {
            $hook->update(['processed_at' => now(), 'error' => 'tópico ignorado']);

            return ['status' => 'ignored'];
        }
        try {
            // cobrança da própria plataforma (recarga de carteira, plano — ADR-071): mesma notificação, outra conta
            $uid = (string) ($body['user_id'] ?? '');
            $platform = app(PlatformCheckout::class);
            if ($platform->ownsNotification($uid) || ($platform->enabled() && ! PaymentAccount::where('mp_user_id', $uid)->exists())) {
                $mp = $platform->fetch($dataId);
                if (! str_starts_with((string) ($mp['external_reference'] ?? ''), 'plat_')) {
                    throw new TrackingException('unknown_payment', 'Pagamento sem referência da plataforma.', 422);
                }
                $platform->apply($mp);
                $hook->update(['processed_at' => now()]);

                return ['status' => 'processed'];
            }
            $account = PaymentAccount::where('mp_user_id', $uid)->where('status', 'connected')->first();
            if (! $account) {
                throw new TrackingException('unknown_seller', 'Conta do vendedor não encontrada.', 422);
            }
            $mp = $this->mp->payment($account, $dataId);
            $this->applyPayment($account, $mp);
            $hook->update(['processed_at' => now()]);

            return ['status' => 'processed'];
        } catch (Throwable $e) {
            return $this->webhookFailed($hook, $e);
        }
    }

    /**
     * Recusa definitiva (valor diferente, conta desconhecida) encerra o aviso. Falha passageira (API fora do ar,
     * banco) fica sem processed_at e responde 500: é assim que o Mercado Pago sabe que precisa mandar de novo.
     */
    private function webhookFailed(PaymentWebhook $hook, Throwable $e): array
    {
        $final = $e instanceof TrackingException && $e->status < 500;
        $hook->update(['error' => mb_substr($e->getMessage(), 0, 300), 'processed_at' => $final ? now() : null]);
        Log::warning('marcenaria.webhook_failed', ['request_id' => $hook->request_id, 'error' => $e->getMessage(), 'retry' => ! $final]);

        return ['status' => $final ? 'error' : 'retry'];
    }

    /** Aplica o estado do pagamento vindo da API (pública para teste com dados simulados). */
    public function applyPayment(PaymentAccount $account, array $mp): ?Payment
    {
        $p = Payment::where('idempotency_key', (string) ($mp['external_reference'] ?? ''))->where('workshop_id', $account->workshop_id)->first();
        if (! $p) {
            throw new TrackingException('unknown_payment', 'Pagamento sem referência conhecida.', 422);
        }
        $amount = (int) round(((float) ($mp['transaction_amount'] ?? 0)) * 100);
        if ($amount !== (int) $p->amount_cents || ($mp['currency_id'] ?? 'BRL') !== 'BRL') {
            $p->update(['provider_data' => ['mismatch' => true, 'mp' => self::slim($mp)]]);
            throw new TrackingException('amount_mismatch', "Valor do Mercado Pago ({$amount}) diferente do pedido ({$p->amount_cents}).", 422);
        }
        $status = (string) ($mp['status'] ?? 'pending');
        $fee = (int) round(array_sum(array_map(fn ($f) => (float) ($f['amount'] ?? 0), array_filter((array) ($mp['fee_details'] ?? []), fn ($f) => ($f['type'] ?? '') !== 'application_fee'))) * 100);
        $appFee = (int) round(array_sum(array_map(fn ($f) => (float) ($f['amount'] ?? 0), array_filter((array) ($mp['fee_details'] ?? []), fn ($f) => ($f['type'] ?? '') === 'application_fee'))) * 100);

        return DB::transaction(function () use ($p, $mp, $status, $fee, $appFee) {
            $p->refresh();
            $map = ['approved' => 'approved', 'authorized' => 'in_process', 'in_process' => 'in_process', 'in_mediation' => 'in_process', 'pending' => 'pending', 'rejected' => 'rejected',
                'cancelled' => 'cancelled', 'refunded' => 'refunded', 'charged_back' => 'charged_back'];
            $new = $map[$status] ?? 'pending';
            $p->update(['provider_payment_id' => (string) $mp['id'], 'status' => $new, 'method' => mb_substr((string) ($mp['payment_type_id'] ?? ''), 0, 16) ?: null,
                'installments' => (int) ($mp['installments'] ?? 1), 'fee_cents' => $fee, 'marketplace_fee_cents' => $appFee ?: $p->marketplace_fee_cents,
                'net_cents' => (int) round(((float) ($mp['transaction_details']['net_received_amount'] ?? 0)) * 100), 'provider_data' => self::slim($mp),
                'approved_at' => $new === 'approved' ? ($p->approved_at ?? now()) : $p->approved_at]);
            $o = $p->order;
            if ($new === 'approved' && $o->status === 'awaiting_payment') {
                $this->moveOrder($o, 'paid', null);
                Commission::firstOrCreate(['payment_id' => $p->id], ['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'rate_bp' => (int) ($o->commission_bp ?? $o->quote?->price_snapshot['params']['commission_bp'] ?? 0),
                    'amount_cents' => $p->marketplace_fee_cents, 'status' => 'collected']);
            } elseif (in_array($new, ['refunded', 'charged_back'], true) && in_array($o->status, ['paid', 'in_production'], true)) {
                $o->update(['status' => 'refunded', 'cancelled_at' => now()]);
                $o->project?->update(['status' => 'cancelled']);
                Commission::where('payment_id', $p->id)->update(['status' => 'refunded']);
                $this->ops->recordRefund($o, $p);
            }
            $this->audit->log('marcenaria.payment_'.$new, $o, ['payment' => $p->id, 'mp' => (string) $mp['id']], null);

            return $p;
        });
    }

    private static function slim(array $mp): array
    {
        return array_intersect_key($mp, array_flip(['id', 'status', 'status_detail', 'payment_type_id', 'payment_method_id', 'transaction_amount', 'currency_id', 'date_approved',
            'date_created', 'external_reference', 'installments', 'fee_details', 'live_mode', 'collector_id']));
    }

    /** Baixa manual (pagamento direto à marcenaria), só se a plataforma permitir. A comissão fica "a faturar". */
    public function offlinePayment(Order $o, User $by, string $method): Order
    {
        if (! $this->settings->bool('offline_payment_allowed', false)) {
            throw new TrackingException('offline_disabled', 'A plataforma não permite baixa manual de pagamento.', 422);
        }
        if ($o->status !== 'awaiting_payment') {
            throw new TrackingException('not_payable', 'Este pedido não está aguardando pagamento.', 422);
        }

        return DB::transaction(function () use ($o, $by, $method) {
            $p = Payment::create(['order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'provider' => 'offline', 'idempotency_key' => (string) Str::uuid(), 'method' => $method,
                'status' => 'approved', 'amount_cents' => $o->total_cents, 'marketplace_fee_cents' => $o->commission_cents, 'net_cents' => $o->total_cents, 'approved_at' => now()]);
            if ($o->commission_cents > 0) {
                Commission::create(['payment_id' => $p->id, 'order_id' => $o->id, 'workshop_id' => $o->workshop_id, 'rate_bp' => (int) ($o->commission_bp ?? $o->quote?->price_snapshot['params']['commission_bp'] ?? 0),
                    'amount_cents' => $o->commission_cents, 'status' => 'pending']);
            }
            $this->moveOrder($o, 'paid', $by);
            $this->audit->log('marcenaria.payment_offline', $o, ['method' => $method], $by->id);

            return $o;
        });
    }

    public function refund(Order $o, User $by, ?string $reason): Order
    {
        if (! in_array($o->status, ['paid'], true)) {
            throw new TrackingException('not_refundable', 'Só pedidos pagos e ainda não em produção podem ser estornados pelo sistema.', 422);
        }
        $p = $o->payments()->where('status', 'approved')->first() ?? throw new TrackingException('no_payment', 'Pagamento aprovado não encontrado.', 422);
        $ref = Refund::create(['payment_id' => $p->id, 'amount_cents' => $p->amount_cents, 'reason' => $reason ? mb_substr($reason, 0, 200) : null, 'status' => 'requested', 'requested_by_user_id' => $by->id]);
        if ($p->provider === 'mercadopago') {
            $a = PaymentAccount::where('workshop_id', $o->workshop_id)->firstOrFail();
            $res = $this->mp->refund($a, (string) $p->provider_payment_id, 'refund-'.$ref->id.'-'.$p->idempotency_key);
            $ref->update(['provider_refund_id' => isset($res['id']) ? (string) $res['id'] : null, 'status' => ($res['status'] ?? '') === 'approved' ? 'approved' : 'requested']);
            if ($ref->status !== 'approved') {
                return $o; // confirmação chega pelo webhook (status refunded)
            }
        } else {
            $ref->update(['status' => 'approved']);
        }
        DB::transaction(function () use ($o, $p) {
            $p->update(['status' => 'refunded']);
            Commission::where('payment_id', $p->id)->update(['status' => 'refunded']);
            $this->moveOrder($o, 'refunded', null);
        });
        $this->audit->log('marcenaria.refund', $o, ['refund' => $ref->id], $by->id);

        return $o;
    }

    // ------------------------------------------------------------------ andamento do pedido

    public function setStatus(Order $o, User $by, string $to): Order
    {
        if (! in_array($to, OrderFlow::MANUAL, true)) {
            throw new TrackingException('invalid_status', 'Esta mudança não é manual.', 422);
        }
        if (! in_array($to, OrderFlow::manualNext($o->status, $o->kind), true) && $to !== 'cancelled') {
            throw new TrackingException('invalid_transition', 'Mudança não disponível para este pedido.', 422);
        }
        if ($to === 'cancelled' && $o->status !== 'awaiting_payment') {
            throw new TrackingException('use_refund', 'Pedido já pago: use o estorno.', 422);
        }
        if ($to === 'in_production' && $o->project) {
            $p = $o->project;
            if ($p->is_preliminary || ! $p->technical_validated_at) {
                throw new TrackingException('not_validated', 'O projeto precisa estar validado tecnicamente para ir à produção.', 422);
            }
            $final = CuttingPlan::where('project_version_id', $p->current_version_id)->where('status', 'final')->exists();
            if ($o->kind !== 'project_only' && ! $final) {
                throw new TrackingException('plan_not_final', 'Finalize o plano de corte da versão validada antes de produzir.', 422);
            }
        }
        $this->moveOrder($o, $to, $by);

        return $o;
    }

    /** Usado também pelo serviço de projetos digitais (primeiro download conclui o pedido). */
    public function moveOrder(Order $o, string $to, ?User $by): void
    {
        if (! OrderFlow::can($o->status, $to, $o->kind)) {
            throw new TrackingException('invalid_transition', 'Não é possível ir de "'.(OrderFlow::LABELS[$o->status] ?? $o->status).'" para "'.(OrderFlow::LABELS[$to] ?? $to).'".', 422);
        }
        $upd = ['status' => $to];
        if ($to === 'paid') {
            $upd['paid_at'] = now();
        }
        if ($to === 'completed') {
            $upd['completed_at'] = now();
        }
        if (in_array($to, ['cancelled', 'refunded'], true)) {
            $upd['cancelled_at'] = now();
        }
        $o->update($upd);
        app(ProposalService::class)->billStages($o, $to); // cronograma por etapa (ADR-079)
        DB::afterCommit(fn () => app(AutomationService::class)->onOrderStatus($o, $to)); // avisos (ADR-082)
        if ($o->project && isset(OrderFlow::PROJECT_STATUS[$to])) {
            $o->project->update(['status' => OrderFlow::PROJECT_STATUS[$to]]);
        }
        if ($to === 'paid' && ($pay = $o->payments()->where('status', 'approved')->first())) {
            $this->ops->recordSale($o->loadMissing('customer'), $pay);
        }
        if ($to === 'paid') {
            app(ChargeService::class)->settleOrder($o);
        }
        if ($to === 'refunded' && ($pay = $o->payments()->where('status', 'refunded')->first())) {
            $this->ops->recordRefund($o->loadMissing('customer'), $pay);
        }
        if ($to === 'in_production' && $by) {
            $this->ops->consumeHardware($o, $by->id);
        }
        $this->ops->syncStage($o, $to);
        if ($to === 'in_production' && ! ProductionOrder::where('order_id', $o->id)->exists()) {
            ProductionOrder::create(['workshop_id' => $o->workshop_id, 'order_id' => $o->id, 'project_id' => $o->project_id, 'code' => 'OP-'.substr($o->code, 4), 'stage' => 'backlog', 'started_at' => now()]);
        }
        if ($to === 'paid' && $o->kind === 'digital' && $o->digital_product_id) {
            DigitalProduct::whereKey($o->digital_product_id)->increment('sales_count');
        }
        if ($to === 'completed' && $o->kind !== 'digital') {
            // garantia legal de 90 dias para bens duráveis (CDC, art. 26, II) + política da marcenaria
            Warranty::firstOrCreate(['order_id' => $o->id], ['workshop_id' => $o->workshop_id, 'starts_on' => now()->toDateString(), 'ends_on' => now()->addDays(90)->toDateString(),
                'terms' => $o->workshop?->warranty_policy, 'status' => 'active']);
            $o->workshop?->increment('contracts_count');
        }
        $this->audit->log('marcenaria.order_'.$to, $o, [], $by?->id);
        $this->notify->send('mc.order', ['order_id' => $o->id, 'status' => $to, 'status_label' => OrderFlow::LABELS[$to] ?? $to], [$o->customer_user_id]);
    }
}
