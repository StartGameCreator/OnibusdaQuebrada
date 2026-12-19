<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Proposal;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\Contract;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderPaymentStage;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\QuoteDecision;
use App\Domains\Marcenaria\Models\QuoteLink;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\CommerceService;
use App\Domains\Marcenaria\Services\McNotifier;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * Proposta comercial (ADR-079, seção 14): condições (prazo, garantia, pagamento, cronograma por etapa), link público
 * protegido (token aleatório; só o hash fica no banco; expira e pode ser revogado), aprovação/pedido de alteração/recusa
 * pela internet com data, hora, versão, identidade e hash do conteúdo, e conversão em pedido, contrato, ordem de produção,
 * contas a receber, reserva de chapas e rascunho de compra. O conteúdo enviado não muda: nova condição = nova versão.
 */
class ProposalService
{
    public const TRIGGER_BY_STATUS = ['in_production' => 'production', 'in_transit' => 'delivery', 'completed' => 'completion'];

    public function __construct(private readonly AuditLogger $audit) {}

    private function fail(EngineError $e): never
    {
        throw new TrackingException($e->key, $e->getMessage(), 422);
    }

    /** Conteúdo que o cliente vê e aprova — base do hash. */
    public function content(Quote $q): array
    {
        $q->loadMissing('items');

        return ['number' => $q->number, 'version' => (int) $q->version, 'mode' => $q->commercial_mode, 'valid_until' => $q->valid_until?->toDateString(),
            'project_version_id' => (int) $q->project_version_id, 'engine_hash' => $q->price_snapshot['engine_hash'] ?? null,
            'items' => $q->items->sortBy('position')->map(fn ($i) => [$i->kind, $i->description, (string) (float) $i->quantity, $i->unit, (int) $i->unit_price_cents, (int) $i->total_cents])->values()->all(),
            'totals' => [(int) $q->subtotal_cents, (int) $q->discount_cents, (int) $q->tax_cents, (int) $q->total_cents],
            'terms' => [$q->delivery_days, $q->warranty_text, $q->payment_terms, $q->conditions, $q->payment_methods ?? [], $q->payment_schedule ?? []]];
    }

    public function contentHash(Quote $q): string
    {
        return Proposal::hash($this->content($q));
    }

    private function quote(int $ws, int $id): Quote
    {
        return Quote::where('workshop_id', $ws)->findOrFail($id);
    }

    public function saveTerms(WorkshopMember $m, int $id, array $d): Quote
    {
        $q = $this->quote($m->workshop_id, $id);
        if ($q->status !== 'draft') {
            throw new TrackingException('quote_frozen', 'Proposta enviada não muda: gere uma nova versão.', 409);
        }
        if (! empty($d['customer_id']) && ! Customer::where('workshop_id', $m->workshop_id)->whereKey($d['customer_id'])->exists()) {
            throw new TrackingException('bad_customer', 'Cliente não é desta marcenaria.', 422);
        }
        if (array_key_exists('payment_schedule', $d) && $d['payment_schedule']) {
            try {
                Proposal::schedule((int) $q->total_cents, $d['payment_schedule']);
            } catch (EngineError $e) {
                $this->fail($e);
            }
            $d['payment_schedule'] = array_map(fn ($s) => ['label' => mb_substr($s['label'], 0, 80), 'bp' => (int) $s['bp'], 'trigger' => $s['trigger'], 'due_days' => (int) ($s['due_days'] ?? 0),
                'due_on' => $s['trigger'] === 'date' ? $s['due_on'] : null], array_values($d['payment_schedule']));
        }
        $q->update(array_intersect_key($d, array_flip(['customer_id', 'delivery_days', 'warranty_text', 'payment_terms', 'conditions', 'payment_methods', 'payment_schedule'])));
        $this->audit->log('marcenaria.quote_terms', $q, array_keys($d), $m->user_id);

        return $q;
    }

    // ------------------------------------------------------------------ link público

    public function createLink(WorkshopMember $m, int $id, int $days): array
    {
        $q = $this->quote($m->workshop_id, $id);
        if ($q->status !== 'sent' || $q->isExpired()) {
            throw new TrackingException('quote_not_sent', 'Envie a proposta (e confira a validade) antes de gerar o link.', 422);
        }
        $token = Str::random(48);
        $l = QuoteLink::create(['workshop_id' => $m->workshop_id, 'quote_id' => $q->id, 'token_hash' => hash('sha256', $token),
            'expires_at' => min(now()->addDays($days), $q->valid_until->copy()->endOfDay()), 'created_by' => $m->user_id]);
        $this->audit->log('marcenaria.quote_link_created', $q, ['link' => $l->id], $m->user_id);

        return ['id' => $l->id, 'url' => rtrim((string) config('onibus.marceneiro_frontend_url'), '/').'/proposta/'.$token, 'expires_at' => $l->expires_at->toIso8601String()];
    }

    public function revokeLink(WorkshopMember $m, int $linkId): void
    {
        $l = QuoteLink::where('workshop_id', $m->workshop_id)->findOrFail($linkId);
        $l->update(['revoked_at' => now()]);
        $this->audit->log('marcenaria.quote_link_revoked', $l, [], $m->user_id);
    }

    private function link(string $token): QuoteLink
    {
        $l = QuoteLink::where('token_hash', hash('sha256', $token))->first();
        if (! $l || $l->revoked_at || $l->expires_at->isPast()) {
            throw new TrackingException('link_invalid', 'Link inválido ou vencido. Peça um novo à marcenaria.', 404);
        }

        return $l;
    }

    /** O que o cliente vê pelo link (sem custos, comissão ou margem). */
    public function publicView(string $token): array
    {
        $l = $this->link($token);
        $l->increment('views', 1, ['last_viewed_at' => now()]);
        $q = Quote::with('items', 'project.currentVersion', 'workshop')->findOrFail($l->quote_id);
        $w = $q->workshop;
        $snap = $q->project?->currentVersion?->snapshot ?? [];
        $mods = array_map(fn ($x) => ['label' => $x['label'] ?? (McCatalog::FURNITURE[$x['template'] ?? ''] ?? ($x['template'] ?? 'Módulo')), 'width' => $x['params']['width'] ?? null,
            'height' => $x['params']['height'] ?? null, 'depth' => $x['params']['depth'] ?? null], $snap['result']['modules'] ?? []);
        $specs = collect($q->price_snapshot['bom'] ?? [])->map(fn ($b) => ['type' => $b['type'] ?? null, 'name' => $b['name'] ?? null, 'quantity' => $b['quantity'] ?? null, 'unit' => $b['unit'] ?? null])
            ->filter(fn ($b) => $b['name'])->values()->all();
        $stages = [];
        if ($q->payment_schedule) {
            try {
                $stages = Proposal::schedule((int) $q->total_cents, $q->payment_schedule);
            } catch (EngineError) {
                $stages = [];
            }
        }
        $last = QuoteDecision::where('quote_id', $q->id)->orderByDesc('id')->first();

        return ['quote' => $q->toApiArray(false), 'project' => ['title' => $q->project?->title, 'category' => McCatalog::FURNITURE[$q->project?->category] ?? null, 'description' => $q->project?->narrative, 'modules' => $mods],
            'specs' => $specs, 'terms' => ['delivery_days' => $q->delivery_days, 'warranty' => $q->warranty_text ?: $w?->warranty_policy, 'payment_terms' => $q->payment_terms, 'conditions' => $q->conditions,
                'payment_methods' => $q->payment_methods ?? [], 'schedule' => array_map(fn ($s) => $s + ['trigger_label' => Proposal::TRIGGERS[$s['trigger']]], $stages)],
            'company' => ['name' => $w?->trade_name, 'legal_name' => $w?->legal_name, 'document' => $w?->document_masked, 'email' => $w?->public_email,
                'city' => $w?->municipality ? $w->municipality->name.'/'.$w->municipality->uf : null, 'logo' => $w?->logo?->toApiArray()],
            'content_hash' => $q->content_hash, 'can_decide' => $q->status === 'sent' && ! $q->isExpired(), 'expires_at' => $l->expires_at->toIso8601String(),
            'last_decision' => $last ? ['decision' => $last->decision, 'name' => $last->signer_name, 'at' => $last->created_at->toIso8601String(), 'version' => $last->version] : null];
    }

    public function recordDecision(Quote $q, string $decision, array $d): QuoteDecision
    {
        $doc = isset($d['document']) ? preg_replace('/\D/', '', $d['document']) : null;

        return QuoteDecision::create(['workshop_id' => $q->workshop_id, 'quote_id' => $q->id, 'version' => (int) $q->version, 'decision' => $decision, 'signer_name' => mb_substr($d['name'] ?? '—', 0, 120),
            'signer_document_masked' => $doc ? Proposal::maskDocument($doc) : null, 'signer_document_hash' => $doc ? hash_hmac('sha256', $doc, (string) config('app.key')) : null,
            'signer_email' => $d['email'] ?? null, 'message' => isset($d['message']) ? mb_substr((string) $d['message'], 0, 2000) : null, 'content_hash' => $q->content_hash ?? $this->contentHash($q),
            'via' => $d['via'], 'user_id' => $d['user_id'] ?? null, 'ip' => $d['ip'] ?? null, 'user_agent' => isset($d['user_agent']) ? mb_substr($d['user_agent'], 0, 200) : null, 'created_at' => now()]);
    }

    /** Aprovar, pedir alteração ou recusar pelo link (ou registrar aceite presencial pelo painel). */
    public function decide(Quote $q, string $decision, array $d): array
    {
        return DB::transaction(function () use ($q, $decision, $d) {
            $q = Quote::lockForUpdate()->findOrFail($q->id);
            if ($q->status !== 'sent' || $q->isExpired()) {
                throw new TrackingException('quote_unavailable', $q->isExpired() ? 'A validade desta proposta acabou. Peça uma atualização.' : 'Esta proposta já foi respondida ou substituída.', 409);
            }
            if ($q->project_version_id !== $q->project->current_version_id) {
                throw new TrackingException('quote_outdated', 'O projeto mudou depois desta proposta. Peça a versão nova.', 409);
            }
            if ($q->content_hash && $q->content_hash !== $this->contentHash($q)) {
                throw new TrackingException('content_changed', 'O conteúdo desta proposta não confere com o enviado. Peça uma nova versão.', 409);
            }
            $dec = $this->recordDecision($q, $decision, $d);
            $order = null;
            if ($decision === 'approved') {
                $order = app(CommerceService::class)->orderFromQuote($q, (int) $q->project->customer_user_id, $d['address'] ?? null, $d['user_id'] ?? null);
            } else {
                $q->update(['status' => $decision === 'rejected' ? 'rejected' : 'changes_requested', 'decided_at' => now()]);
                if ($decision === 'rejected') {
                    $q->project->update(['status' => 'awaiting_validation']);
                }
            }
            $this->audit->log('marcenaria.quote_decision', $q, ['decision' => $decision, 'via' => $d['via'], 'order' => $order?->code], $d['user_id'] ?? null);
            try {
                app(McNotifier::class)->send('mc.quote_decision', ['quote_id' => $q->id, 'workshop_id' => $q->workshop_id, 'decision' => $decision],
                    app(WorkshopAccess::class)->notifyIds($q->workshop_id, 'quotes.manage'));
            } catch (Throwable) {
                // aviso é cortesia: a decisão já está gravada
            }

            return ['decision_id' => $dec->id, 'decision' => $decision, 'order_id' => $order?->id, 'order_code' => $order?->code];
        });
    }

    public function decideByLink(string $token, array $d): array
    {
        $l = $this->link($token);

        return $this->decide(Quote::findOrFail($l->quote_id), $d['decision'], $d + ['via' => 'link']);
    }

    // ------------------------------------------------------------------ cronograma de pagamento

    /** Cria as etapas do pedido pelo cronograma da proposta; "na aprovação" e "em data" já viram contas a receber. */
    public function createStages(Quote $q, Order $o): void
    {
        if (! $q->payment_schedule || OrderPaymentStage::where('order_id', $o->id)->exists()) {
            return;
        }
        foreach (Proposal::schedule((int) $o->total_cents, $q->payment_schedule) as $i => $s) {
            $st = OrderPaymentStage::create(['workshop_id' => $o->workshop_id, 'order_id' => $o->id, 'position' => $i + 1, 'label' => $s['label'], 'trigger' => $s['trigger'],
                'due_on' => $s['due_on'], 'due_days' => $s['due_days'], 'amount_cents' => $s['amount_cents']]);
            if (in_array($s['trigger'], ['approval', 'date'], true)) {
                $this->bill($st, $o);
            }
        }
    }

    private function bill(OrderPaymentStage $st, Order $o): void
    {
        $chart = ChartAccount::where('workshop_id', $o->workshop_id)->where('legacy_category', 'venda')->first();
        $t = FinancialTransaction::create(['workshop_id' => $o->workshop_id, 'kind' => 'receivable', 'category' => 'venda', 'chart_account_id' => $chart?->id, 'order_id' => $o->id,
            'project_id' => $o->project_id, 'description' => mb_substr("{$o->code} — {$st->label}", 0, 200), 'amount_cents' => $st->amount_cents,
            'due_on' => $st->trigger === 'date' && $st->due_on ? $st->due_on : today()->addDays($st->due_days), 'status' => 'open', 'counterparty' => $o->customer?->name, 'installment_number' => $st->position]);
        $st->update(['status' => 'billed', 'transaction_id' => $t->id, 'billed_at' => now()]);
    }

    /** Pedido mudou de etapa: cobra as parcelas presas a esse momento. */
    public function billStages(Order $o, string $status): void
    {
        $trigger = self::TRIGGER_BY_STATUS[$status] ?? null;
        if (! $trigger) {
            return;
        }
        foreach (OrderPaymentStage::where('order_id', $o->id)->where('status', 'pending')->where('trigger', $trigger)->orderBy('position')->get() as $st) {
            $this->bill($st, $o);
        }
    }

    /** Pagamento integral pelo Mercado Pago: parcelas do cronograma ainda abertas deixam de valer (sem cobrar em dobro). */
    public function settledByPayment(Order $o): void
    {
        foreach (OrderPaymentStage::where('order_id', $o->id)->whereIn('status', ['pending', 'billed'])->get() as $st) {
            if ($st->transaction_id) {
                FinancialTransaction::whereKey($st->transaction_id)->where('status', 'open')->where('paid_principal_cents', 0)
                    ->update(['status' => 'cancelled', 'reversal_reason' => 'Pedido pago integralmente pelo Mercado Pago', 'reversed_at' => now()]);
            }
            $st->update(['status' => 'cancelled']);
        }
    }

    // ------------------------------------------------------------------ painel

    public function list(WorkshopMember $m, array $f): array
    {
        $qs = Quote::where('workshop_id', $m->workshop_id)->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->with('project:id,title,code')->orderByDesc('id')->limit(300)->get();
        $orders = Order::whereIn('quote_id', $qs->pluck('id'))->get(['id', 'code', 'quote_id', 'status'])->keyBy('quote_id');
        $last = QuoteDecision::whereIn('quote_id', $qs->pluck('id'))->orderBy('id')->get()->keyBy('quote_id');
        $views = QuoteLink::whereIn('quote_id', $qs->pluck('id'))->selectRaw('quote_id, sum(views) as v')->groupBy('quote_id')->pluck('v', 'quote_id');

        return $qs->map(fn ($q) => ['id' => $q->id, 'number' => $q->number, 'version' => $q->version, 'status' => $q->isExpired() ? 'expired' : $q->status,
            'status_label' => Quote::STATUS[$q->isExpired() ? 'expired' : $q->status] ?? $q->status, 'total_cents' => (int) $q->total_cents, 'valid_until' => $q->valid_until?->toDateString(),
            'project' => $q->project ? ['id' => $q->project->id, 'title' => $q->project->title] : null, 'views' => (int) ($views[$q->id] ?? 0),
            'last_decision' => ($d = $last[$q->id] ?? null) ? ['decision' => $d->decision, 'name' => $d->signer_name, 'at' => $d->created_at->toIso8601String()] : null,
            'order' => ($o = $orders[$q->id] ?? null) ? ['id' => $o->id, 'code' => $o->code, 'status' => $o->status] : null, 'sent_at' => $q->sent_at?->toIso8601String()])->values()->all();
    }

    public function detail(WorkshopMember $m, int $id): array
    {
        $q = $this->quote($m->workshop_id, $id);
        $o = Order::where('quote_id', $q->id)->first();

        return ['quote' => $q->toApiArray($m->can('costs.view')) + ['customer_id' => $q->customer_id, 'delivery_days' => $q->delivery_days, 'warranty_text' => $q->warranty_text,
            'payment_terms' => $q->payment_terms, 'conditions' => $q->conditions, 'payment_methods' => $q->payment_methods ?? [], 'payment_schedule' => $q->payment_schedule ?? [],
            'content_hash' => $q->content_hash, 'hash_ok' => ! $q->content_hash || $q->content_hash === $this->contentHash($q)],
            'project' => ['id' => $q->project_id, 'title' => $q->project?->title, 'validated' => (bool) $q->project?->technical_validated_at && ! $q->project?->is_preliminary],
            'links' => QuoteLink::where('quote_id', $q->id)->orderByDesc('id')->get()->map(fn ($l) => ['id' => $l->id, 'expires_at' => $l->expires_at->toIso8601String(), 'revoked' => (bool) $l->revoked_at,
                'views' => $l->views, 'last_viewed_at' => $l->last_viewed_at?->toIso8601String()])->all(),
            'decisions' => QuoteDecision::where('quote_id', $q->id)->orderBy('id')->get()->map(fn ($d) => ['decision' => $d->decision, 'version' => $d->version, 'name' => $d->signer_name,
                'document' => $d->signer_document_masked, 'via' => $d->via, 'message' => $d->message, 'ip' => $d->ip, 'content_hash' => $d->content_hash, 'at' => $d->created_at->toIso8601String()])->all(),
            'order' => $o ? ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'production_order' => ProductionOrder::where('order_id', $o->id)->value('code'),
                'stages' => OrderPaymentStage::where('order_id', $o->id)->orderBy('position')->get()->map(fn ($s) => ['label' => $s->label, 'trigger' => $s->trigger, 'trigger_label' => Proposal::TRIGGERS[$s->trigger] ?? $s->trigger,
                    'amount_cents' => (int) $s->amount_cents, 'status' => $s->status, 'transaction_id' => $s->transaction_id])->all()] : null,
            'contracts' => Contract::where('quote_id', $q->id)->orWhere(fn ($w) => $w->whereNotNull('order_id')->where('order_id', $o?->id ?? 0))->orderByDesc('id')->get(['id', 'code', 'title', 'status', 'signed_at'])->toArray(),
            'triggers' => Proposal::TRIGGERS];
    }

    /** Conversões da proposta aprovada (seção 14). */
    public function convert(WorkshopMember $m, int $id, string $what, array $d): array
    {
        $q = $this->quote($m->workshop_id, $id);
        if ($what === 'inperson') { // aceite presencial registrado pela marcenaria (com o nome de quem aceitou)
            return $this->decide($q, 'approved', ['name' => $d['signer_name'], 'document' => $d['signer_document'] ?? null, 'via' => 'inperson', 'user_id' => $m->user_id, 'message' => $d['note'] ?? null]);
        }
        $o = Order::where('quote_id', $q->id)->first() ?? throw new TrackingException('not_approved', 'A proposta ainda não foi aprovada.', 422);
        $p = $q->project;
        $out = match ($what) {
            'production_order' => (function () use ($o, $p) {
                if (! $p->technical_validated_at || $p->is_preliminary) {
                    throw new TrackingException('not_validated', 'Projeto sem validação técnica: não gera ordem de produção.', 422);
                }
                $po = ProductionOrder::firstOrCreate(['order_id' => $o->id], ['workshop_id' => $o->workshop_id, 'project_id' => $o->project_id, 'code' => 'OP-'.substr($o->code, 4), 'stage' => 'backlog']);

                return ['production_order' => $po->code, 'created' => $po->wasRecentlyCreated];
            })(),
            'reserve' => (function () use ($m, $q, $p) {
                $res = [];
                foreach (collect($q->price_snapshot['bom'] ?? [])->where('type', 'sheet')->whereNotNull('material_id') as $b) {
                    try {
                        app(StockService::class)->reserve($m, $p->id, null, (int) $b['material_id'], (int) ceil((float) $b['quantity']));
                        $res[] = ['material' => $b['name'], 'reserved' => (int) ceil((float) $b['quantity'])];
                    } catch (TrackingException $e) {
                        $res[] = ['material' => $b['name'], 'error' => $e->getMessage()];
                    }
                }

                return ['reservations' => $res];
            })(),
            'purchase' => (function () use ($m, $p) {
                $short = collect(app(MrpService::class)->run($m->workshop_id)['items'])->filter(fn ($i) => $i['net'] > 0 && collect($i['demands'])->contains('project_id', $p->id));
                $rows = $short->filter(fn ($i) => $i['vendor_id'])->map(fn ($i) => ['item_type' => $i['item_type'], 'item_id' => $i['item_id'], 'quantity' => $i['net'], 'vendor_id' => $i['vendor_id'], 'unit_cost_cents' => $i['last_cost_cents'] ?? 0])->values()->all();

                return ['orders' => $rows ? app(MrpService::class)->purchase($m, $rows) : [], 'without_vendor' => $short->whereNull('vendor_id')->pluck('name')->values()->all()];
            })(),
            'receivables' => (function () use ($q, $o) {
                if (! $q->payment_schedule) {
                    throw new TrackingException('no_schedule', 'A proposta não tem cronograma de pagamento.', 422);
                }
                $this->createStages($q, $o);

                return ['stages' => OrderPaymentStage::where('order_id', $o->id)->count()];
            })(),
            default => throw new TrackingException('bad_conversion', 'Conversão desconhecida.', 422),
        };
        $this->audit->log('marcenaria.quote_convert', $q, ['what' => $what], $m->user_id);

        return $out;
    }
}
