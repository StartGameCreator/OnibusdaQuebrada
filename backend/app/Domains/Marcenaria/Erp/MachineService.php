<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Models\Maintenance;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;

/**
 * Máquinas e estações (ADR-077, seção 22): cadastro técnico, custo/hora, capacidade diária, uso (pelas etapas apontadas)
 * e manutenção preventiva (por horas de uso ou data) e corretiva. Nenhum comando é enviado aos equipamentos.
 */
class MachineService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function list(WorkshopMember $m): array
    {
        $ws = $m->workshop_id;
        $centers = WorkCenter::where('workshop_id', $ws)->orderBy('status')->orderBy('name')->get();
        $lastPrev = Maintenance::where('workshop_id', $ws)->where('kind', 'preventive')->where('status', 'done')->selectRaw('work_center_id, max(done_at) as at')->groupBy('work_center_id')->pluck('at', 'work_center_id');
        $next = Maintenance::where('workshop_id', $ws)->where('status', 'scheduled')->orderBy('due_on')->get()->groupBy('work_center_id');
        $cost = $m->can('costs.view');

        return $centers->map(function ($c) use ($lastPrev, $next, $cost) {
            $since = $lastPrev[$c->id] ?? null;
            $minutes = (int) ProductionOperation::where('work_center_id', $c->id)->where('status', 'done')->when($since, fn ($q) => $q->where('finished_at', '>', $since))->sum('actual_minutes');
            $month = (int) ProductionOperation::where('work_center_id', $c->id)->where('status', 'done')->where('finished_at', '>', now()->subDays(30))->sum('actual_minutes');
            $n = ($next[$c->id] ?? collect())->first();
            $due = $c->preventive_every_hours && $minutes >= $c->preventive_every_hours * 60;

            return ['id' => $c->id, 'kind' => $c->kind, 'type' => $c->type, 'type_label' => McCatalog::MACHINE_TYPES[$c->type] ?? $c->type, 'name' => $c->name, 'manufacturer' => $c->manufacturer,
                'model' => $c->model, 'serial' => $c->serial, 'capacity_note' => $c->capacity_note, 'restrictions' => $c->restrictions, 'power_kw' => $c->power_kw,
                'daily_minutes' => (int) $c->daily_minutes, 'status' => $c->status, 'preventive_every_hours' => $c->preventive_every_hours, 'integration_note' => $c->integration_note,
                'hours_since_preventive' => round($minutes / 60, 1), 'hours_30d' => round($month / 60, 1), 'preventive_due' => $due || ($n && $n->kind === 'preventive' && $n->due_on && $n->due_on->lte(today())),
                'next_maintenance' => $n ? ['id' => $n->id, 'kind' => $n->kind, 'due_on' => $n->due_on?->toDateString(), 'description' => $n->description] : null,
                'energy_kwh_30d' => $c->power_kw !== null ? round($c->power_kw * $month / 60, 1) : null]
                + ($cost ? ['hourly_cost_cents' => $c->hourly_cost_cents] : []);
        })->values()->all();
    }

    public function save(WorkshopMember $m, ?int $id, array $d): WorkCenter
    {
        if (! $m->can('costs.view')) {
            unset($d['hourly_cost_cents']);
        }
        $c = $id ? WorkCenter::where('workshop_id', $m->workshop_id)->findOrFail($id) : new WorkCenter(['workshop_id' => $m->workshop_id]);
        if (WorkCenter::where('workshop_id', $m->workshop_id)->where('name', $d['name'] ?? $c->name)->when($c->id, fn ($q) => $q->where('id', '!=', $c->id))->exists()) {
            throw new TrackingException('duplicate_name', 'Já existe uma máquina ou estação com esse nome.', 422);
        }
        $c->fill(array_intersect_key($d, array_flip(['kind', 'type', 'name', 'manufacturer', 'model', 'serial', 'capacity_note', 'restrictions', 'hourly_cost_cents', 'power_kw',
            'daily_minutes', 'status', 'preventive_every_hours', 'integration_note', 'branch_id'])))->save();
        $this->audit->log('marcenaria.machine_saved', $c, array_keys($d), $m->user_id);

        return $c;
    }

    /** Histórico de uso: etapas concluídas nesta máquina. */
    public function usage(WorkshopMember $m, int $id): array
    {
        $c = WorkCenter::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $ops = ProductionOperation::where('work_center_id', $c->id)->whereIn('status', ['done', 'in_progress', 'paused'])->orderByDesc('started_at')->limit(200)->get();
        $pos = ProductionOrder::whereIn('id', $ops->pluck('production_order_id'))->pluck('code', 'id');

        return ['usage' => $ops->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'order' => $pos[$o->production_order_id] ?? null, 'status' => $o->status, 'minutes' => (int) $o->actual_minutes,
            'started_at' => $o->started_at?->toIso8601String(), 'finished_at' => $o->finished_at?->toIso8601String()])->all(),
            'maintenance' => Maintenance::where('work_center_id', $c->id)->orderByDesc('id')->limit(100)->get()->map(fn ($x) => $this->mArray($x, $m->can('costs.view')))->all()];
    }

    public function mArray(Maintenance $x, bool $cost): array
    {
        return ['id' => $x->id, 'work_center_id' => $x->work_center_id, 'kind' => $x->kind, 'status' => $x->status, 'due_on' => $x->due_on?->toDateString(), 'done_at' => $x->done_at?->toIso8601String(),
            'description' => $x->description, 'downtime_minutes' => $x->downtime_minutes] + ($cost ? ['cost_cents' => $x->cost_cents] : []);
    }

    public function maintenances(WorkshopMember $m, array $f): array
    {
        $names = WorkCenter::where('workshop_id', $m->workshop_id)->pluck('name', 'id');

        return Maintenance::where('workshop_id', $m->workshop_id)->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))->orderByRaw("case when status = 'scheduled' then 0 else 1 end")
            ->orderBy('due_on')->orderByDesc('id')->limit(300)->get()->map(fn ($x) => $this->mArray($x, $m->can('costs.view')) + ['machine' => $names[$x->work_center_id] ?? null])->all();
    }

    /** Agenda (preventiva) ou registra (corretiva). Corretiva em andamento põe a máquina em manutenção: o PCP não deixa iniciar etapa nela. */
    public function addMaintenance(WorkshopMember $m, array $d): Maintenance
    {
        $c = WorkCenter::where('workshop_id', $m->workshop_id)->findOrFail($d['work_center_id']);
        $x = Maintenance::create(['workshop_id' => $m->workshop_id, 'work_center_id' => $c->id, 'kind' => $d['kind'], 'status' => 'scheduled', 'due_on' => $d['due_on'] ?? null,
            'description' => $d['description'], 'user_id' => $m->user_id]);
        if ($d['kind'] === 'corrective' && ! empty($d['stop_machine'])) {
            $c->update(['status' => 'maintenance']);
        }
        $this->audit->log('marcenaria.maintenance_added', $x, ['kind' => $x->kind], $m->user_id);

        return $x;
    }

    public function finishMaintenance(WorkshopMember $m, int $id, array $d): Maintenance
    {
        $x = Maintenance::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($x->status !== 'scheduled') {
            throw new TrackingException('maintenance_closed', 'Manutenção já encerrada.', 409);
        }
        $x->update(['status' => ($d['cancel'] ?? false) ? 'cancelled' : 'done', 'done_at' => now(), 'cost_cents' => $m->can('costs.view') ? ($d['cost_cents'] ?? null) : null,
            'downtime_minutes' => $d['downtime_minutes'] ?? null, 'description' => isset($d['note']) && $d['note'] !== '' ? mb_substr($x->description.' — '.$d['note'], 0, 500) : $x->description]);
        $c = WorkCenter::find($x->work_center_id);
        if ($c?->status === 'maintenance' && ! Maintenance::where('work_center_id', $c->id)->where('kind', 'corrective')->where('status', 'scheduled')->exists()) {
            $c->update(['status' => 'active']);
        }
        $this->audit->log('marcenaria.maintenance_'.$x->status, $x, [], $m->user_id);

        return $x;
    }
}
