<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\Scheduler;
use App\Domains\Marcenaria\Engine\ShopFloor;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\OperationEvent;
use App\Domains\Marcenaria\Models\OperationType;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPhoto;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\QualityInspection;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Media\Services\WebpConverter;
use App\Domains\Tracking\Exceptions\TrackingException;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * PCP (ADR-077, seção 20): ordens de produção com etapas configuráveis, liberação só com validação técnica, apontamento
 * (início, pausa, conclusão) com tempo executado, checklist, fotos, dependências, programação por capacidade finita
 * (`Engine/Scheduler`) e cargas por máquina e por pessoa. O Kanban antigo (`stage`) acompanha a primeira etapa aberta.
 */
class PcpService
{
    public const OP_STATUSES = ['pending' => 'A fazer', 'in_progress' => 'Em andamento', 'paused' => 'Pausada', 'done' => 'Concluída', 'skipped' => 'Dispensada'];

    public function __construct(private readonly AuditLogger $audit, private readonly OperationsService $ops, private readonly TraceService $trace) {}

    // ------------------------------------------------------------------ configuração

    /** Etapas da marcenaria; na primeira vez cria as 16 etapas padrão (tempo e máquina em branco). */
    public function types(int $ws): array
    {
        if (! OperationType::where('workshop_id', $ws)->exists()) {
            $i = 0;
            foreach (McCatalog::DEFAULT_OPERATIONS as $key => [$name, $stage, $step, $quality, $on, $check]) {
                OperationType::create(['workshop_id' => $ws, 'key' => $key, 'name' => $name, 'stage' => $stage, 'piece_step' => $step, 'quality_kind' => $quality,
                    'default_on' => $on, 'checklist' => $check, 'position' => ++$i * 10]);
            }
        }

        return OperationType::where('workshop_id', $ws)->orderBy('position')->orderBy('id')->get()->map(fn ($t) => [
            'id' => $t->id, 'key' => $t->key, 'name' => $t->name, 'stage' => $t->stage, 'piece_step' => $t->piece_step, 'position' => $t->position,
            'default_minutes' => $t->default_minutes, 'default_work_center_id' => $t->default_work_center_id, 'checklist' => $t->checklist ?? [],
            'quality_kind' => $t->quality_kind, 'default_on' => $t->default_on, 'active' => $t->active])->all();
    }

    public function saveType(WorkshopMember $m, ?int $id, array $d): OperationType
    {
        $this->types($m->workshop_id);
        if (isset($d['default_work_center_id']) && $d['default_work_center_id']) {
            $this->center($m->workshop_id, (int) $d['default_work_center_id']);
        }
        $d['checklist'] = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 160), $d['checklist'] ?? []), fn ($x) => $x !== ''));
        $t = $id ? OperationType::where('workshop_id', $m->workshop_id)->findOrFail($id) : new OperationType(['workshop_id' => $m->workshop_id,
            'key' => 'custom_'.Str::lower(Str::random(8)), 'position' => (int) OperationType::where('workshop_id', $m->workshop_id)->max('position') + 10]);
        $t->fill(array_intersect_key($d, array_flip(['name', 'stage', 'piece_step', 'position', 'default_minutes', 'default_work_center_id', 'checklist', 'quality_kind', 'default_on', 'active'])))->save();
        $this->audit->log('marcenaria.pcp_type_saved', $t, ['key' => $t->key], $m->user_id);

        return $t;
    }

    /** Calendário de trabalho (dias úteis, início e jornada padrão), guardado nas configurações da marcenaria. */
    public function settings(int $ws): array
    {
        $s = Workshop::whereKey($ws)->value('pos_settings');
        $s = is_string($s) ? json_decode($s, true) : ($s ?? []);

        return ['workdays' => $s['pcp_workdays'] ?? [1, 2, 3, 4, 5], 'day_start' => $s['pcp_day_start'] ?? '08:00', 'day_minutes' => (int) ($s['pcp_day_minutes'] ?? 480)];
    }

    public function saveSettings(WorkshopMember $m, array $d): array
    {
        $w = Workshop::findOrFail($m->workshop_id);
        $w->update(['pos_settings' => array_merge($w->pos_settings ?? [], ['pcp_workdays' => array_values(array_unique(array_map('intval', $d['workdays']))),
            'pcp_day_start' => $d['day_start'], 'pcp_day_minutes' => (int) $d['day_minutes']])]);
        $this->audit->log('marcenaria.pcp_settings', $w, $d, $m->user_id);

        return $this->settings($m->workshop_id);
    }

    private function center(int $ws, int $id): WorkCenter
    {
        return WorkCenter::where('workshop_id', $ws)->find($id) ?? throw new TrackingException('center_not_found', 'Máquina ou estação não encontrada.', 422);
    }

    private function assertMember(int $ws, ?int $userId): void
    {
        if ($userId && ! WorkshopMember::where('workshop_id', $ws)->where('user_id', $userId)->where('status', 'active')->exists()) {
            throw new TrackingException('not_member', 'Essa pessoa não é da equipe.', 422);
        }
    }

    // ------------------------------------------------------------------ ordens

    /** Motivo que impede liberar a fabricação (null = pode liberar). */
    public function releaseBlock(ProductionOrder $po): ?string
    {
        if ($po->project_id) {
            $p = Project::find($po->project_id);
            if (! $p || ! $p->technical_validated_at || $p->is_preliminary) {
                return 'O projeto ainda não tem a validação técnica obrigatória.';
            }
        }
        if (! ProductionOperation::where('production_order_id', $po->id)->exists()) {
            return 'Defina as etapas da ordem antes de liberar.';
        }

        return null;
    }

    private function find(int $ws, int $id): ProductionOrder
    {
        return ProductionOrder::where('workshop_id', $ws)->findOrFail($id);
    }

    /** Lista de prioridades: ordens abertas (e entregues nos últimos 30 dias). */
    public function orders(int $ws, array $f): array
    {
        $list = ProductionOrder::where('workshop_id', $ws)
            ->when(($f['scope'] ?? 'open') === 'open', fn ($q) => $q->where('stage', '!=', 'delivered'), fn ($q) => $q->where(fn ($w) => $w->where('stage', '!=', 'delivered')->orWhere('updated_at', '>', now()->subDays(30))))
            ->orderBy('priority')->orderByRaw('due_on is null')->orderBy('due_on')->orderBy('id')->limit(500)->get();
        $orders = Order::whereIn('id', $list->pluck('order_id')->filter())->with('customer:id,name')->get()->keyBy('id');
        $projects = Project::whereIn('id', $list->pluck('project_id')->filter())->get(['id', 'title', 'code', 'technical_validated_at', 'is_preliminary'])->keyBy('id');
        $stats = ProductionOperation::whereIn('production_order_id', $list->pluck('id'))->selectRaw("production_order_id, count(*) as n, sum(case when status in ('done','skipped') then 1 else 0 end) as d, sum(actual_minutes) as m")
            ->groupBy('production_order_id')->get()->keyBy('production_order_id');
        $ncs = Nonconformity::whereIn('production_order_id', $list->pluck('id'))->where('status', '!=', 'closed')->selectRaw('production_order_id, count(*) as n')->groupBy('production_order_id')->pluck('n', 'production_order_id');
        $current = ProductionOperation::whereIn('production_order_id', $list->pluck('id'))->whereNotIn('status', ['done', 'skipped'])->orderBy('position')->get()->groupBy('production_order_id');

        return $list->map(function ($po) use ($orders, $projects, $stats, $ncs, $current) {
            $o = $orders[$po->order_id] ?? null;
            $p = $projects[$po->project_id] ?? null;
            $s = $stats[$po->id] ?? null;
            $cur = ($current[$po->id] ?? collect())->first();

            return ['id' => $po->id, 'code' => $po->code, 'stage' => $po->stage, 'stage_label' => McCatalog::PRODUCTION_STAGES[$po->stage] ?? $po->stage, 'priority' => (int) $po->priority,
                'due_on' => $po->due_on?->toDateString(), 'planned_start' => $po->planned_start?->toDateString(), 'planned_end' => $po->planned_end?->toDateString(),
                'late' => $po->due_on && $po->stage !== 'delivered' && ($po->planned_end ? $po->planned_end->gt($po->due_on) : $po->due_on->lt(today())),
                'released_at' => $po->released_at?->toIso8601String(), 'validated' => ! $p || ($p->technical_validated_at && ! $p->is_preliminary),
                'operations' => (int) ($s->n ?? 0), 'done' => (int) ($s->d ?? 0), 'actual_minutes' => (int) ($s->m ?? 0), 'open_ncs' => (int) ($ncs[$po->id] ?? 0),
                'current' => $cur ? ['id' => $cur->id, 'name' => $cur->name, 'status' => $cur->status] : null,
                'order' => $o ? ['id' => $o->id, 'code' => $o->code, 'customer' => $o->customer?->name] : null, 'project' => $p ? ['id' => $p->id, 'title' => $p->title, 'code' => $p->code] : null];
        })->values()->all();
    }

    public function opArray(ProductionOperation $op, $users = [], $centers = []): array
    {
        return ['id' => $op->id, 'production_order_id' => $op->production_order_id, 'operation_type_id' => $op->operation_type_id, 'name' => $op->name, 'stage' => $op->stage,
            'piece_step' => $op->piece_step, 'position' => $op->position, 'status' => $op->status, 'status_label' => self::OP_STATUSES[$op->status] ?? $op->status,
            'assigned_user_id' => $op->assigned_user_id, 'assigned' => $op->assigned_user_id ? ($users[$op->assigned_user_id] ?? null) : null,
            'work_center_id' => $op->work_center_id, 'work_center' => $op->work_center_id ? ($centers[$op->work_center_id] ?? null) : null,
            'planned_start' => $op->planned_start?->toIso8601String(), 'planned_end' => $op->planned_end?->toIso8601String(), 'started_at' => $op->started_at?->toIso8601String(),
            'finished_at' => $op->finished_at?->toIso8601String(), 'estimated_minutes' => $op->estimated_minutes,
            'actual_minutes' => $op->status === 'in_progress' ? $this->liveMinutes($op) : (int) $op->actual_minutes, 'checklist' => $op->checklist ?? [], 'depends_on' => $op->depends_on ?? [],
            'materials' => $op->materials ?? [], 'notes' => $op->notes, 'quality_kind' => $op->quality_kind, 'is_rework' => $op->is_rework, 'nonconformity_id' => $op->nonconformity_id];
    }

    private function liveMinutes(ProductionOperation $op): int
    {
        $ev = OperationEvent::where('operation_id', $op->id)->orderBy('at')->orderBy('id')->get()->map(fn ($e) => [$e->kind, $e->at->getTimestamp()])->all();

        return ShopFloor::minutes($ev, now()->getTimestamp());
    }

    private function names(int $ws): array
    {
        return [WorkshopMember::where('workshop_id', $ws)->with('user:id,name')->get()->mapWithKeys(fn ($m) => [$m->user_id => $m->user?->name])->all(),
            WorkCenter::where('workshop_id', $ws)->pluck('name', 'id')->all()];
    }

    public function order(WorkshopMember $m, int $id): array
    {
        $po = $this->find($m->workshop_id, $id);
        [$users, $centers] = $this->names($m->workshop_id);
        $ops = ProductionOperation::where('production_order_id', $po->id)->orderBy('position')->orderBy('id')->get();
        $o = $po->order_id ? Order::with('customer:id,name')->find($po->order_id) : null;
        $p = $po->project_id ? Project::find($po->project_id) : null;
        $photos = ProductionPhoto::whereIn('operation_id', $ops->pluck('id'))->orderBy('id')->get(['id', 'operation_id', 'created_at'])->groupBy('operation_id');
        $labor = null;
        if ($m->can('costs.view')) {
            $rates = WorkCenter::where('workshop_id', $m->workshop_id)->pluck('hourly_cost_cents', 'id');
            $labor = ['cents' => 0, 'complete' => true];
            foreach ($ops as $op) {
                if ($op->actual_minutes > 0) {
                    $rate = $op->work_center_id ? ($rates[$op->work_center_id] ?? null) : null;
                    $rate === null ? $labor['complete'] = false : $labor['cents'] += intdiv($op->actual_minutes * $rate + 59, 60);
                }
            }
        }
        $steps = ProductionPiece::where('production_order_id', $po->id)->selectRaw("coalesce(last_step, 'none') as s, count(*) as n")->groupBy('s')->pluck('n', 's');

        return ['id' => $po->id, 'code' => $po->code, 'stage' => $po->stage, 'priority' => (int) $po->priority, 'due_on' => $po->due_on?->toDateString(), 'notes' => $po->notes,
            'planned_start' => $po->planned_start?->toDateString(), 'planned_end' => $po->planned_end?->toDateString(), 'released_at' => $po->released_at?->toIso8601String(),
            'release_block' => $po->released_at ? null : $this->releaseBlock($po),
            'order' => $o ? ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'customer' => $o->customer?->name] : null,
            'project' => $p ? ['id' => $p->id, 'title' => $p->title, 'code' => $p->code, 'validated' => (bool) $p->technical_validated_at && ! $p->is_preliminary] : null,
            'operations' => $ops->map(fn ($op) => $this->opArray($op, $users, $centers) + ['photos' => ($photos[$op->id] ?? collect())->pluck('id')->all()])->values()->all(),
            'pieces' => ['total' => (int) $steps->sum(), 'by_step' => $steps->all()], 'labor' => $labor,
            'inspections' => QualityInspection::where('production_order_id', $po->id)->orderByDesc('id')->limit(50)->get()->map(fn ($i) => ['id' => $i->id, 'kind' => $i->kind,
                'kind_label' => McCatalog::QUALITY_KINDS[$i->kind][0] ?? $i->kind, 'passed' => $i->passed, 'operation_id' => $i->operation_id, 'user' => $users[$i->user_id] ?? null, 'at' => $i->created_at?->toIso8601String()])->all(),
            'nonconformities' => Nonconformity::where('production_order_id', $po->id)->orderByDesc('id')->get()->map(fn ($n) => ['id' => $n->id, 'code' => $n->code, 'cause' => $n->cause,
                'cause_label' => McCatalog::NC_CAUSES[$n->cause] ?? $n->cause, 'status' => $n->status, 'severity' => $n->severity])->all(),
            'members' => $users, 'centers' => $centers];
    }

    public function updateOrder(WorkshopMember $m, int $id, array $d): ProductionOrder
    {
        $po = $this->find($m->workshop_id, $id);
        $po->update(array_intersect_key($d, array_flip(['priority', 'due_on', 'planned_start', 'planned_end', 'notes'])));
        $this->audit->log('marcenaria.pcp_order_updated', $po, $d, $m->user_id);

        return $po;
    }

    /** Cria as etapas da ordem a partir das etapas configuradas (em sequência: cada uma depende da anterior) e as peças rastreáveis. */
    public function generate(WorkshopMember $m, int $id, ?array $typeIds): array
    {
        $po = $this->find($m->workshop_id, $id);
        $this->types($m->workshop_id);

        return DB::transaction(function () use ($m, $po, $typeIds) {
            ProductionOrder::whereKey($po->id)->lockForUpdate()->first();
            if (ProductionOperation::where('production_order_id', $po->id)->exists()) {
                throw new TrackingException('already_generated', 'Esta ordem já tem etapas. Adicione ou dispense etapas uma a uma.', 409);
            }
            $types = OperationType::where('workshop_id', $m->workshop_id)->where('active', true)
                ->when($typeIds !== null, fn ($q) => $q->whereIn('id', $typeIds), fn ($q) => $q->where('default_on', true))->orderBy('position')->orderBy('id')->get();
            if ($types->isEmpty()) {
                throw new TrackingException('no_types', 'Escolha ao menos uma etapa.', 422);
            }
            $prev = null;
            $i = 0;
            foreach ($types as $t) {
                $op = ProductionOperation::create(['workshop_id' => $m->workshop_id, 'production_order_id' => $po->id, 'operation_type_id' => $t->id, 'name' => $t->name, 'stage' => $t->stage,
                    'piece_step' => $t->piece_step, 'position' => ++$i * 10, 'estimated_minutes' => $t->default_minutes, 'work_center_id' => $t->default_work_center_id,
                    'quality_kind' => $t->quality_kind, 'depends_on' => $prev ? [$prev] : [], 'checklist' => array_map(fn ($l) => ['label' => $l, 'done' => false], $t->checklist ?? [])]);
                $prev = $op->id;
            }
            $pieces = $this->trace->generate($po);
            $this->audit->log('marcenaria.pcp_generated', $po, ['operations' => $types->count(), 'pieces' => $pieces], $m->user_id);

            return ['operations' => $types->count(), 'pieces' => $pieces];
        });
    }

    public function addOperation(WorkshopMember $m, int $poId, array $d): ProductionOperation
    {
        $po = $this->find($m->workshop_id, $poId);
        $t = isset($d['operation_type_id']) ? OperationType::where('workshop_id', $m->workshop_id)->findOrFail($d['operation_type_id']) : null;
        $op = ProductionOperation::create(['workshop_id' => $m->workshop_id, 'production_order_id' => $po->id, 'operation_type_id' => $t?->id, 'name' => $d['name'] ?? $t?->name ?? 'Etapa',
            'stage' => $t?->stage, 'piece_step' => $t?->piece_step, 'quality_kind' => $t?->quality_kind, 'estimated_minutes' => $d['estimated_minutes'] ?? $t?->default_minutes,
            'work_center_id' => $t?->default_work_center_id, 'position' => (int) ProductionOperation::where('production_order_id', $po->id)->max('position') + 10, 'depends_on' => [],
            'checklist' => array_map(fn ($l) => ['label' => $l, 'done' => false], $t?->checklist ?? [])]);
        $this->audit->log('marcenaria.pcp_op_added', $op, ['po' => $po->id], $m->user_id);

        return $op;
    }

    private function op(int $ws, int $id, bool $lock = false): ProductionOperation
    {
        return ProductionOperation::where('workshop_id', $ws)->when($lock, fn ($q) => $q->lockForUpdate())->findOrFail($id);
    }

    public function updateOperation(WorkshopMember $m, int $id, array $d): ProductionOperation
    {
        $op = $this->op($m->workshop_id, $id);
        if (array_key_exists('assigned_user_id', $d)) {
            $this->assertMember($m->workshop_id, $d['assigned_user_id']);
        }
        if (! empty($d['work_center_id'])) {
            $this->center($m->workshop_id, (int) $d['work_center_id']);
        }
        if (array_key_exists('depends_on', $d)) {
            $ids = array_values(array_unique(array_map('intval', $d['depends_on'] ?? [])));
            $valid = ProductionOperation::where('production_order_id', $op->production_order_id)->whereIn('id', $ids)->where('id', '!=', $op->id)->pluck('id')->all();
            if (count($valid) !== count($ids)) {
                throw new TrackingException('bad_dependency', 'Dependência precisa ser outra etapa desta mesma ordem.', 422);
            }
            $d['depends_on'] = $ids;
        }
        if (array_key_exists('materials', $d)) {
            $d['materials'] = array_values(array_map(fn ($x) => ['name' => mb_substr((string) ($x['name'] ?? ''), 0, 80), 'quantity' => (float) ($x['quantity'] ?? 0), 'unit' => mb_substr((string) ($x['unit'] ?? ''), 0, 8)],
                array_filter($d['materials'] ?? [], fn ($x) => trim((string) ($x['name'] ?? '')) !== '')));
        }
        $op->update(array_intersect_key($d, array_flip(['name', 'assigned_user_id', 'work_center_id', 'estimated_minutes', 'planned_start', 'planned_end', 'notes', 'depends_on', 'materials', 'position'])));
        $this->audit->log('marcenaria.pcp_op_updated', $op, array_keys($d), $m->user_id);

        return $op;
    }

    public function checklist(WorkshopMember $m, int $id, int $index, bool $done): ProductionOperation
    {
        $op = $this->op($m->workshop_id, $id);
        $c = $op->checklist ?? [];
        if (! isset($c[$index])) {
            throw new TrackingException('bad_item', 'Item do checklist não encontrado.', 422);
        }
        $c[$index] = ['label' => $c[$index]['label'], 'done' => $done] + ($done ? ['by' => $m->user_id, 'at' => now()->toIso8601String()] : []);
        $op->update(['checklist' => $c]);

        return $op;
    }

    /** Apontamento: start, pause, resume, finish, reopen, skip. Fabricação só com a ordem liberada e as dependências concluídas. */
    public function act(WorkshopMember $m, int $id, string $action, ?string $note): ProductionOperation
    {
        $op = DB::transaction(function () use ($m, $id, $action, $note) {
            $op = $this->op($m->workshop_id, $id, true);
            $po = ProductionOrder::findOrFail($op->production_order_id);
            $from = $op->status;
            $ok = ['start' => ['pending'], 'resume' => ['paused'], 'pause' => ['in_progress'], 'finish' => ['in_progress', 'paused'], 'reopen' => ['done', 'skipped'], 'skip' => ['pending']][$action];
            if (! in_array($from, $ok, true)) {
                throw new TrackingException('bad_transition', 'Esta etapa está "'.(self::OP_STATUSES[$from] ?? $from).'".', 409);
            }
            if (in_array($action, ['start', 'resume'], true)) {
                if (! $po->released_at) {
                    throw new TrackingException('not_released', 'A ordem ainda não foi liberada para fabricação.', 422);
                }
                $pending = ProductionOperation::whereIn('id', $op->depends_on ?? [])->whereNotIn('status', ['done', 'skipped'])->pluck('name');
                if ($pending->isNotEmpty()) {
                    throw new TrackingException('deps_pending', 'Conclua antes: '.$pending->join(', ').'.', 422);
                }
                if ($op->work_center_id && ($c = WorkCenter::find($op->work_center_id)) && $c->status !== 'active') {
                    throw new TrackingException('center_unavailable', "{$c->name} está ".($c->status === 'maintenance' ? 'em manutenção' : 'desativada').'.', 422);
                }
            }
            if (in_array($action, ['skip', 'reopen'], true) && trim((string) $note) === '') {
                throw new TrackingException('note_required', 'Diga o motivo.', 422);
            }
            if ($action === 'finish') {
                if (collect($op->checklist ?? [])->contains(fn ($i) => empty($i['done']))) {
                    throw new TrackingException('checklist_open', 'Marque todos os itens do checklist antes de concluir.', 422);
                }
                if ($op->quality_kind) {
                    $last = QualityInspection::where('operation_id', $op->id)->orderByDesc('id')->first();
                    if (! $last?->passed) {
                        throw new TrackingException('inspection_required', 'Esta etapa exige inspeção "'.(McCatalog::QUALITY_KINDS[$op->quality_kind][0] ?? $op->quality_kind).'" aprovada.', 422);
                    }
                }
            }
            OperationEvent::create(['operation_id' => $op->id, 'kind' => $action, 'user_id' => $m->user_id, 'note' => $note ? mb_substr($note, 0, 300) : null, 'at' => now()]);
            $to = ['start' => 'in_progress', 'resume' => 'in_progress', 'pause' => 'paused', 'finish' => 'done', 'reopen' => 'paused', 'skip' => 'skipped'][$action];
            $upd = ['status' => $to];
            if ($action === 'start') {
                $upd['started_at'] = $op->started_at ?? now();
                $upd['assigned_user_id'] = $op->assigned_user_id ?? $m->user_id;
            }
            if (in_array($action, ['pause', 'finish'], true)) {
                $upd['actual_minutes'] = $this->liveMinutes($op);
            }
            $upd['finished_at'] = $action === 'finish' ? now() : ($action === 'reopen' ? null : $op->finished_at);
            $op->update($upd);
            if ($action === 'finish' && $op->piece_step) {
                $this->trace->stepAll($po, $op->piece_step, $op->id, $m->user_id);
            }
            if ($action === 'finish' && $op->nonconformity_id) {
                app(QualityService::class)->recalc(Nonconformity::find($op->nonconformity_id));
            }
            $this->audit->log('marcenaria.pcp_op_'.$action, $op, ['from' => $from, 'note' => $note], $m->user_id);

            return $op;
        });
        $this->syncStage($op->production_order_id, $m->user_id);

        return $op->refresh();
    }

    /** Kanban antigo acompanha a primeira etapa aberta; todas concluídas = entregue. Usa o mesmo caminho do quadro (baixa das chapas em corte). */
    public function syncStage(int $poId, int $userId): void
    {
        $po = ProductionOrder::find($poId);
        $ops = ProductionOperation::where('production_order_id', $poId)->orderBy('position')->orderBy('id')->get();
        if (! $po || $ops->isEmpty()) {
            return;
        }
        $open = $ops->first(fn ($o) => ! in_array($o->status, ['done', 'skipped'], true));
        $stage = $open ? ($open->stage ?? $po->stage) : 'delivered';
        if ($stage !== $po->stage && isset(McCatalog::PRODUCTION_STAGES[$stage])) {
            $this->ops->moveCard((int) $po->workshop_id, $po->id, ['stage' => $stage], $userId);
        }
    }

    public function release(WorkshopMember $m, int $id): ProductionOrder
    {
        $po = $this->find($m->workshop_id, $id);
        if ($po->released_at) {
            return $po;
        }
        if ($why = $this->releaseBlock($po)) {
            throw new TrackingException('release_blocked', $why, 422);
        }
        $po->update(['released_at' => now(), 'released_by' => $m->user_id]);
        $this->audit->log('marcenaria.pcp_released', $po, [], $m->user_id);

        return $po;
    }

    // ------------------------------------------------------------------ programação e visões

    private function calendar(int $ws, CarbonImmutable $day0): Scheduler
    {
        $s = $this->settings($ws);
        [$h, $mi] = array_map('intval', explode(':', $s['day_start']) + [0, 0]);

        return new Scheduler(['weekday0' => $day0->dayOfWeekIso, 'workdays' => $s['workdays'], 'day_start' => $h * 60 + $mi, 'day_minutes' => $s['day_minutes']]);
    }

    /** Programa as etapas abertas das ordens liberadas a partir de agora. Sem $apply é só prévia. */
    public function schedule(WorkshopMember $m, bool $apply): array
    {
        $ws = $m->workshop_id;
        $day0 = CarbonImmutable::today();
        $now = (int) floor($day0->diffInMinutes(now()));
        $cal = $this->calendar($ws, $day0);
        $pos = ProductionOrder::where('workshop_id', $ws)->whereNotNull('released_at')->where('stage', '!=', 'delivered')->get()->keyBy('id');
        $list = ProductionOperation::whereIn('production_order_id', $pos->keys())->whereNotIn('status', ['done', 'skipped'])->get()->keyBy('id');
        $centers = WorkCenter::where('workshop_id', $ws)->where('status', '!=', 'inactive')->pluck('daily_minutes', 'id')->map(fn ($v) => (int) $v)->all();
        $input = [];
        $noTime = [];
        foreach ($list as $op) {
            $po = $pos[$op->production_order_id];
            $left = $op->estimated_minutes === null ? 0 : max(0, (int) $op->estimated_minutes - ($op->status === 'in_progress' || $op->status === 'paused' ? (int) $op->actual_minutes : 0));
            if ($op->estimated_minutes === null) {
                $noTime[] = ['id' => $op->id, 'name' => $op->name, 'order' => $po->code];
            }
            $input[$op->id] = ['minutes' => $left, 'center' => $op->work_center_id && isset($centers[$op->work_center_id]) ? (int) $op->work_center_id : null,
                'deps' => array_map('intval', $op->depends_on ?? []), 'prio' => (int) $po->priority,
                'due' => $po->due_on ? (int) ($day0->diffInDays(CarbonImmutable::parse($po->due_on->toDateString()), false) * 1440 + 1439) : null,
                'earliest' => $now, 'seq' => $po->id * 10000 + (int) $op->position];
        }
        $r = $cal->plan($input, $centers);
        $at = fn (int $min) => $day0->addMinutes($min);
        $late = [];
        foreach ($r['plan'] as $id => $p) {
            if ($p['late']) {
                $late[$list[$id]->production_order_id] = $pos[$list[$id]->production_order_id]->code;
            }
        }
        if ($apply) {
            DB::transaction(function () use ($r, $at, $list, $pos) {
                foreach ($r['plan'] as $id => $p) {
                    $list[$id]->update(['planned_start' => $at($p['start']), 'planned_end' => $at($p['end'])]);
                }
                foreach ($pos as $po) {
                    $mine = array_filter($r['plan'], fn ($p, $id) => $list[$id]->production_order_id === $po->id, ARRAY_FILTER_USE_BOTH);
                    if ($mine) {
                        $po->update(['planned_start' => $at(min(array_column($mine, 'start')))->toDateString(), 'planned_end' => $at(max(array_column($mine, 'end')))->toDateString()]);
                    }
                }
            });
            $this->audit->log('marcenaria.pcp_scheduled', null, ['operations' => count($r['plan'])], $m->user_id);
        }

        return ['operations' => array_map(fn ($id, $p) => ['id' => $id, 'name' => $list[$id]->name, 'order' => $pos[$list[$id]->production_order_id]->code,
            'start' => $at($p['start'])->toIso8601String(), 'end' => $at($p['end'])->toIso8601String(), 'late' => $p['late']], array_keys($r['plan']), $r['plan']),
            'late_orders' => array_values($late), 'without_time' => $noTime, 'unscheduled' => array_values($r['unscheduled']), 'applied' => $apply,
            'waiting_release' => ProductionOrder::where('workshop_id', $ws)->whereNull('released_at')->where('stage', '!=', 'delivered')->pluck('code')->all()];
    }

    /** Etapas para Kanban, calendário e carga por pessoa (filtros: período, pessoa, máquina, situação). */
    public function operations(int $ws, array $f): array
    {
        [$users, $centers] = $this->names($ws);
        $q = ProductionOperation::where('workshop_id', $ws)
            ->when($f['from'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('planned_end', '>=', $v)->orWhereNull('planned_end')))
            ->when($f['to'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('planned_start', '<=', $v.' 23:59:59')->orWhereNull('planned_start')))
            ->when($f['user_id'] ?? null, fn ($q, $v) => $q->where('assigned_user_id', $v))->when($f['work_center_id'] ?? null, fn ($q, $v) => $q->where('work_center_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->whereIn('status', explode(',', $v)), fn ($q) => $q->where(fn ($w) => $w->whereNotIn('status', ['done', 'skipped'])->orWhere('finished_at', '>', now()->subDays(7))));
        $list = $q->orderByRaw('planned_start is null')->orderBy('planned_start')->orderBy('production_order_id')->orderBy('position')->limit(1000)->get();
        $pos = ProductionOrder::whereIn('id', $list->pluck('production_order_id'))->get(['id', 'code', 'priority', 'released_at', 'due_on'])->keyBy('id');

        return $list->map(fn ($op) => $this->opArray($op, $users, $centers) + ['order' => ($po = $pos[$op->production_order_id] ?? null) ? ['id' => $po->id, 'code' => $po->code,
            'priority' => (int) $po->priority, 'released' => (bool) $po->released_at, 'due_on' => $po->due_on?->toDateString()] : null])->values()->all();
    }

    /** Carga planejada por dia: máquinas (com capacidade) e pessoas (só minutos — a jornada de cada pessoa entra com o módulo de funcionários). */
    public function capacity(int $ws, string $from, string $to): array
    {
        $day0 = CarbonImmutable::parse($from)->startOfDay();
        $end = CarbonImmutable::parse($to)->endOfDay();
        $cal = $this->calendar($ws, $day0);
        [$users] = $this->names($ws);
        $centers = WorkCenter::where('workshop_id', $ws)->where('status', '!=', 'inactive')->orderBy('name')->get();
        $ops = ProductionOperation::where('workshop_id', $ws)->whereNotNull('planned_start')->whereNotNull('planned_end')->where('planned_end', '>=', $day0)->where('planned_start', '<=', $end)->get();
        $iv = fn ($op, $key) => ['key' => $key, 'start' => max(0, (int) floor($day0->diffInMinutes($op->planned_start, false))), 'end' => max(0, (int) ceil($day0->diffInMinutes($op->planned_end, false)))];
        $byCenter = $cal->load($ops->whereNotNull('work_center_id')->map(fn ($op) => $iv($op, (int) $op->work_center_id))->values()->all(), $centers->pluck('daily_minutes', 'id')->map(fn ($v) => (int) $v)->all());
        $byUser = $cal->load($ops->whereNotNull('assigned_user_id')->map(fn ($op) => $iv($op, (int) $op->assigned_user_id))->values()->all());
        $days = [];
        for ($d = 0, $c = $day0; $c->lte($end) && $d < 62; $d++, $c = $c->addDay()) {
            $days[$d] = ['date' => $c->toDateString(), 'workday' => $cal->isWorkday($d)];
        }
        $map = fn (array $load) => array_map(fn ($d) => $load[$d] ?? 0, array_keys($days));

        return ['days' => array_values($days),
            'centers' => $centers->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'status' => $c->status, 'daily_minutes' => (int) $c->daily_minutes, 'load' => $map($byCenter[$c->id] ?? [])])->values()->all(),
            'users' => collect($byUser)->map(fn ($l, $uid) => ['id' => (int) $uid, 'name' => $users[$uid] ?? null, 'load' => $map($l)])->values()->all(),
            'unassigned' => $ops->whereNull('assigned_user_id')->count(), 'without_center' => $ops->whereNull('work_center_id')->count()];
    }

    // ------------------------------------------------------------------ fotos (disco privado)

    public function addPhoto(WorkshopMember $m, ?int $opId, ?int $ncId, UploadedFile $file): ProductionPhoto
    {
        $opId && $this->op($m->workshop_id, $opId);
        $ncId && Nonconformity::where('workshop_id', $m->workshop_id)->findOrFail($ncId);
        try {
            $r = app(WebpConverter::class)->convert($file->getRealPath(), [1600], 80, 200);
        } catch (Throwable $e) {
            throw new TrackingException('bad_photo', $e->getMessage(), 422);
        }
        $data = end($r['files']);
        $path = "marcenaria-pcp/{$m->workshop_id}/".Str::uuid().'.webp';
        Storage::disk('local')->put($path, $data);

        return ProductionPhoto::create(['workshop_id' => $m->workshop_id, 'operation_id' => $opId, 'nonconformity_id' => $ncId, 'path' => $path, 'bytes' => strlen($data),
            'user_id' => $m->user_id, 'created_at' => now()]);
    }

    public function photo(WorkshopMember $m, int $id): ProductionPhoto
    {
        return ProductionPhoto::where('workshop_id', $m->workshop_id)->findOrFail($id);
    }
}
