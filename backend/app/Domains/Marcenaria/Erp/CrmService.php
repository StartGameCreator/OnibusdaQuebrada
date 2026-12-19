<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\CrmActivity;
use App\Domains\Marcenaria\Models\CrmDeal;
use App\Domains\Marcenaria\Models\CrmPipeline;
use App\Domains\Marcenaria\Models\CrmStage;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\QuoteRequest;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/** CRM (ADR-075, seção 13): funis Kanban, negócios, atividades e visão 360° do cliente — sempre filtrado pela marcenaria. */
class CrmService
{
    public function __construct(private readonly AuditLogger $audit, private readonly CreditService $credits) {}

    /** Funil padrão com as 12 etapas do prompt, criado no primeiro uso. */
    public function ensureDefault(int $workshopId): CrmPipeline
    {
        return DB::transaction(function () use ($workshopId) {
            $p = CrmPipeline::where('workshop_id', $workshopId)->orderByDesc('is_default')->orderBy('position')->lockForUpdate()->first();
            if ($p) {
                return $p;
            }
            $p = CrmPipeline::create(['workshop_id' => $workshopId, 'name' => 'Vendas', 'is_default' => true, 'position' => 0]);
            foreach (McCatalog::CRM_DEFAULT_STAGES as $i => [$name, $kind]) {
                CrmStage::create(['pipeline_id' => $p->id, 'name' => $name, 'kind' => $kind, 'position' => $i]);
            }

            return $p;
        });
    }

    public function pipelines(int $workshopId): array
    {
        $this->ensureDefault($workshopId);

        return CrmPipeline::where('workshop_id', $workshopId)->orderBy('position')->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'is_default' => $p->is_default,
            'stages' => CrmStage::where('pipeline_id', $p->id)->orderBy('position')->get(['id', 'name', 'kind', 'position'])])->all();
    }

    private function pipeline(int $workshopId, int $id): CrmPipeline
    {
        return CrmPipeline::where('workshop_id', $workshopId)->findOrFail($id);
    }

    /** Quadro: etapas com os negócios e o valor somado de cada uma. */
    public function board(int $workshopId, int $pipelineId, array $f): array
    {
        $p = $this->pipeline($workshopId, $pipelineId);
        $stages = CrmStage::where('pipeline_id', $p->id)->orderBy('position')->get();
        $deals = CrmDeal::where('workshop_id', $workshopId)->where('pipeline_id', $p->id)->with('customer:id,name')
            ->when($f['owner_user_id'] ?? null, fn ($q, $o) => $q->where('owner_user_id', $o))->when($f['source'] ?? null, fn ($q, $s) => $q->where('source', $s))
            ->when(($f['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->whereLikeText('title', '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%')))
            // negócios ganhos/perdidos há mais de 90 dias saem do quadro (continuam no histórico do cliente)
            ->where(fn ($q) => $q->whereNull('closed_at')->orWhere('closed_at', '>', now()->subDays(90)))
            ->orderBy('position')->orderByDesc('id')->limit(1000)->get();
        $owners = \App\Domains\Identity\Models\User::whereIn('id', $deals->pluck('owner_user_id')->filter()->unique())->pluck('name', 'id');
        $next = CrmActivity::whereIn('deal_id', $deals->pluck('id'))->whereNull('done_at')->whereNotNull('due_at')->orderBy('due_at')->get()->groupBy('deal_id');

        return ['pipeline' => ['id' => $p->id, 'name' => $p->name], 'stages' => $stages->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'kind' => $s->kind,
            'value_cents' => (int) $deals->where('stage_id', $s->id)->sum('value_cents'), 'count' => $deals->where('stage_id', $s->id)->count(),
            'deals' => $deals->where('stage_id', $s->id)->values()->map(fn ($d) => $this->dealArray($d, $owners, $next[$d->id][0] ?? null))])->all(),
            'sources' => McCatalog::LEAD_SOURCES];
    }

    private function dealArray(CrmDeal $d, $owners = null, ?CrmActivity $next = null): array
    {
        return ['id' => $d->id, 'title' => $d->title, 'value_cents' => $d->value_cents !== null ? (int) $d->value_cents : null, 'source' => $d->source,
            'source_label' => McCatalog::LEAD_SOURCES[$d->source] ?? $d->source, 'customer' => $d->customer ? ['id' => $d->customer->id, 'name' => $d->customer->name] : null,
            'owner_user_id' => $d->owner_user_id, 'owner' => $owners[$d->owner_user_id] ?? null, 'stage_id' => $d->stage_id, 'pipeline_id' => $d->pipeline_id,
            'expected_close_on' => $d->expected_close_on?->toDateString(), 'lost_reason' => $d->lost_reason, 'quote_request_id' => $d->quote_request_id, 'project_id' => $d->project_id,
            'closed_at' => $d->closed_at?->toIso8601String(), 'next_activity' => $next ? ['kind' => $next->kind, 'body' => mb_substr($next->body, 0, 80), 'due_at' => $next->due_at?->toIso8601String(),
                'late' => $next->due_at?->isPast() ?? false] : null, 'created_at' => $d->created_at?->toIso8601String()];
    }

    public function saveDeal(WorkshopMember $m, array $d, ?int $id): CrmDeal
    {
        $w = $m->workshop_id;
        $deal = $id ? CrmDeal::where('workshop_id', $w)->findOrFail($id) : new CrmDeal(['workshop_id' => $w]);
        $pipelineId = (int) ($d['pipeline_id'] ?? $deal->pipeline_id ?? $this->ensureDefault($w)->id);
        $this->pipeline($w, $pipelineId);
        $stageId = (int) ($d['stage_id'] ?? $deal->stage_id ?? CrmStage::where('pipeline_id', $pipelineId)->orderBy('position')->value('id'));
        $stage = CrmStage::where('pipeline_id', $pipelineId)->findOrFail($stageId);
        foreach (['customer_id' => Customer::class, 'quote_request_id' => QuoteRequest::class, 'project_id' => Project::class] as $k => $cls) {
            if (! empty($d[$k]) && ! $cls::where('workshop_id', $w)->whereKey($d[$k])->exists()) {
                throw new TrackingException('not_found', 'Cliente, pedido ou projeto não encontrado nesta marcenaria.', 404);
            }
        }
        if (! empty($d['owner_user_id']) && ! WorkshopMember::where('workshop_id', $w)->where('user_id', $d['owner_user_id'])->where('status', 'active')->exists()) {
            throw new TrackingException('not_member', 'O responsável precisa ser da equipe.', 422);
        }
        if ($stage->kind === 'lost' && trim((string) ($d['lost_reason'] ?? $deal->lost_reason)) === '') {
            throw new TrackingException('lost_reason_required', 'Diga por que o cliente foi perdido — ajuda a vender melhor.', 422);
        }
        $deal->fill(array_intersect_key($d, array_flip(['title', 'value_cents', 'source', 'customer_id', 'quote_request_id', 'project_id', 'owner_user_id', 'expected_close_on', 'lost_reason']))
            + ['pipeline_id' => $pipelineId, 'stage_id' => $stage->id]);
        $deal->closed_at = $stage->kind === 'open' ? null : ($deal->closed_at ?? now());
        $deal->owner_user_id ??= $m->user_id;
        $deal->save();
        $this->audit->log('marcenaria.crm_deal_saved', $deal, ['stage' => $stage->name], $m->user_id);

        return $deal;
    }

    /** Arrastar no quadro: muda etapa e posição; ganho/perdido fecha o negócio. */
    public function move(WorkshopMember $m, int $id, int $stageId, int $position, ?string $lostReason): CrmDeal
    {
        $deal = CrmDeal::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $stage = CrmStage::where('pipeline_id', $deal->pipeline_id)->findOrFail($stageId);
        if ($stage->kind === 'lost' && trim((string) ($lostReason ?? $deal->lost_reason)) === '') {
            throw new TrackingException('lost_reason_required', 'Diga por que o cliente foi perdido.', 422);
        }
        DB::transaction(function () use ($deal, $stage, $position, $lostReason) {
            CrmDeal::where('stage_id', $stage->id)->where('position', '>=', $position)->whereKeyNot($deal->id)->increment('position');
            $deal->update(['stage_id' => $stage->id, 'position' => max(0, $position), 'lost_reason' => $stage->kind === 'lost' ? ($lostReason ?? $deal->lost_reason) : $deal->lost_reason,
                'closed_at' => $stage->kind === 'open' ? null : ($deal->closed_at ?? now())]);
        });
        $this->audit->log('marcenaria.crm_deal_moved', $deal, ['stage' => $stage->name], $m->user_id);

        return $deal->refresh();
    }

    /** Funil novo (vazio, com etapas informadas) ou edição de nomes/ordem das etapas. Etapa com negócio não pode ser apagada. */
    public function savePipeline(WorkshopMember $m, array $d, ?int $id): CrmPipeline
    {
        $w = $m->workshop_id;
        if (CrmPipeline::where('workshop_id', $w)->where('name', $d['name'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new TrackingException('name_taken', 'Já existe um funil com este nome.', 422);
        }
        if (count(array_filter($d['stages'], fn ($s) => ($s['kind'] ?? 'open') === 'open')) < 1) {
            throw new TrackingException('invalid_stages', 'O funil precisa de pelo menos uma etapa em aberto.', 422);
        }

        return DB::transaction(function () use ($w, $d, $id, $m) {
            $p = $id ? $this->pipeline($w, $id) : CrmPipeline::create(['workshop_id' => $w, 'name' => $d['name'], 'position' => (int) CrmPipeline::where('workshop_id', $w)->max('position') + 1]);
            $p->update(['name' => $d['name']]);
            $keep = [];
            foreach (array_values($d['stages']) as $i => $s) {
                $st = ! empty($s['id']) ? CrmStage::where('pipeline_id', $p->id)->findOrFail((int) $s['id']) : new CrmStage(['pipeline_id' => $p->id]);
                $st->fill(['name' => $s['name'], 'kind' => in_array($s['kind'] ?? 'open', ['open', 'won', 'lost'], true) ? $s['kind'] : 'open', 'position' => $i])->save();
                $keep[] = $st->id;
            }
            $gone = CrmStage::where('pipeline_id', $p->id)->whereNotIn('id', $keep)->pluck('id');
            if ($gone->isNotEmpty() && CrmDeal::whereIn('stage_id', $gone)->exists()) {
                throw new TrackingException('stage_has_deals', 'Mova os negócios antes de apagar a etapa.', 422);
            }
            CrmStage::whereIn('id', $gone)->delete();
            $this->audit->log('marcenaria.crm_pipeline_saved', $p, ['stages' => count($keep)], $m->user_id);

            return $p;
        });
    }

    /** Traz os pedidos de orçamento do marketplace (e os clientes) para o funil, sem repetir. */
    public function importLeads(WorkshopMember $m): int
    {
        $p = $this->ensureDefault($m->workshop_id);
        $first = CrmStage::where('pipeline_id', $p->id)->orderBy('position')->first();
        $n = 0;
        $leads = QuoteRequest::where('workshop_id', $m->workshop_id)->whereIn('status', ['new', 'contacted', 'visit_scheduled', 'quoted'])
            ->whereNotIn('id', CrmDeal::where('workshop_id', $m->workshop_id)->whereNotNull('quote_request_id')->select('quote_request_id'))->limit(500)->get();
        foreach ($leads as $l) {
            CrmDeal::create(['workshop_id' => $m->workshop_id, 'pipeline_id' => $p->id, 'stage_id' => $first->id, 'customer_id' => $l->customer_id, 'quote_request_id' => $l->id,
                'title' => mb_substr((string) ($l->title ?: 'Pedido de orçamento'), 0, 160), 'source' => 'marketplace', 'owner_user_id' => $m->user_id]);
            $n++;
        }

        return $n;
    }

    public function activities(int $workshopId, ?int $dealId, ?int $customerId): array
    {
        $list = CrmActivity::where('workshop_id', $workshopId)->when($dealId, fn ($q) => $q->where('deal_id', $dealId))->when($customerId, fn ($q) => $q->where('customer_id', $customerId))
            ->orderByRaw('done_at is not null')->orderByDesc('id')->limit(200)->get();
        $names = \App\Domains\Identity\Models\User::whereIn('id', $list->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return $list->map(fn ($a) => ['id' => $a->id, 'deal_id' => $a->deal_id, 'kind' => $a->kind, 'kind_label' => McCatalog::CRM_ACTIVITY_KINDS[$a->kind] ?? $a->kind, 'body' => $a->body,
            'due_at' => $a->due_at?->toIso8601String(), 'done_at' => $a->done_at?->toIso8601String(), 'user' => $names[$a->user_id] ?? null, 'at' => $a->created_at?->toIso8601String()])->all();
    }

    public function addActivity(WorkshopMember $m, array $d): CrmActivity
    {
        $deal = ! empty($d['deal_id']) ? CrmDeal::where('workshop_id', $m->workshop_id)->findOrFail((int) $d['deal_id']) : null;
        $customerId = $d['customer_id'] ?? $deal?->customer_id;
        if ($customerId && ! Customer::where('workshop_id', $m->workshop_id)->whereKey($customerId)->exists()) {
            throw new TrackingException('not_found', 'Cliente não encontrado.', 404);
        }
        if (! $deal && ! $customerId) {
            throw new TrackingException('invalid', 'Escolha o negócio ou o cliente.', 422);
        }
        $a = CrmActivity::create(['workshop_id' => $m->workshop_id, 'deal_id' => $deal?->id, 'customer_id' => $customerId, 'kind' => $d['kind'], 'body' => $d['body'],
            'due_at' => $d['due_at'] ?? null, 'done_at' => empty($d['due_at']) ? now() : null, 'user_id' => $m->user_id]);
        if ($customerId) {
            Customer::whereKey($customerId)->update(['last_contact_at' => now()]);
        }

        return $a;
    }

    /** Visão 360° do cliente: cadastro, crédito, compras (PDV e marketplace), projetos, pedidos, visitas, garantias, negócios e atividades. */
    public function customer360(WorkshopMember $m, int $id): array
    {
        $w = $m->workshop_id;
        $c = Customer::where('workshop_id', $w)->with('municipality')->findOrFail($id);
        $uid = $c->user_id;
        $orders = $uid ? Order::where('workshop_id', $w)->where('customer_user_id', $uid)->orderByDesc('id')->limit(50)->get() : collect();
        $money = $m->can('quotes.manage') || $m->can('finance.view') || $m->can('pos.sell');

        return [
            'customer' => ['id' => $c->id, 'name' => $c->name, 'person_type' => $c->person_type ?? 'pf', 'document_masked' => $c->document_masked, 'email' => $c->email, 'phone' => $c->phone,
                'address' => $c->address, 'contact_name' => $c->contact_name, 'city' => $c->municipality ? $c->municipality->name.'/'.$c->municipality->uf : null, 'municipality_id' => $c->municipality_id,
                'neighborhood' => $c->neighborhood, 'source' => $c->source, 'source_label' => McCatalog::LEAD_SOURCES[$c->source] ?? $c->source, 'tags' => $c->tags ?? [], 'notes' => $c->notes,
                'preferences' => $c->preferences ?? ['materials' => [], 'finishes' => [], 'notes' => null], 'marketplace_user' => (bool) $uid, 'created_at' => $c->created_at?->toIso8601String()],
            'credit_cents' => $money ? $this->credits->balance($w, $c->id) : null,
            'pos_sales' => $money ? PosSale::where('workshop_id', $w)->where('customer_id', $c->id)->whereIn('status', ['completed', 'cancelled'])->orderByDesc('id')->limit(50)
                ->get(['id', 'code', 'status', 'total_cents', 'completed_at'])->map(fn ($s) => ['id' => $s->id, 'code' => $s->code, 'status' => $s->status, 'total_cents' => (int) $s->total_cents, 'at' => $s->completed_at?->toIso8601String()]) : [],
            'orders' => $money ? $orders->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'total_cents' => (int) $o->total_cents, 'channel' => $o->channel, 'at' => $o->created_at?->toIso8601String()]) : [],
            'projects' => $uid ? Project::where('workshop_id', $w)->where('customer_user_id', $uid)->orderByDesc('id')->limit(50)->get(['id', 'title', 'status', 'created_at'])
                ->map(fn ($p) => ['id' => $p->id, 'title' => $p->title, 'status' => $p->status, 'at' => $p->created_at?->toIso8601String()]) : [],
            'requests' => QuoteRequest::where('workshop_id', $w)->where(fn ($q) => $q->where('customer_id', $c->id)->when($uid, fn ($q) => $q->orWhere('customer_user_id', $uid)))
                ->orderByDesc('id')->limit(50)->get(['id', 'title', 'status', 'created_at'])->map(fn ($r) => ['id' => $r->id, 'title' => $r->title, 'status' => $r->status, 'at' => $r->created_at?->toIso8601String()]),
            'visits' => $uid ? Visit::where('workshop_id', $w)->where('customer_user_id', $uid)->orderByDesc('starts_at')->limit(30)->get(['id', 'kind', 'status', 'starts_at'])
                ->map(fn ($v) => ['id' => $v->id, 'kind' => $v->kind, 'status' => $v->status, 'at' => $v->starts_at?->toIso8601String()]) : [],
            'warranties' => Warranty::where('workshop_id', $w)->whereIn('order_id', $orders->pluck('id'))->get(['id', 'order_id', 'starts_on', 'ends_on', 'status'])
                ->map(fn ($x) => ['id' => $x->id, 'order_id' => $x->order_id, 'ends_on' => $x->ends_on?->toDateString(), 'status' => $x->status]),
            'deals' => CrmDeal::where('workshop_id', $w)->where('customer_id', $c->id)->orderByDesc('id')->limit(50)->get()->map(fn ($d) => $this->dealArray($d)),
            'activities' => $this->activities($w, null, $c->id),
        ];
    }
}
