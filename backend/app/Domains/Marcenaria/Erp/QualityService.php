<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\ShopFloor;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\ProductionPiece;
use App\Domains\Marcenaria\Models\QualityChecklist;
use App\Domains\Marcenaria\Models\QualityInspection;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Qualidade (ADR-077, seção 23): checklists por tipo, inspeções imutáveis, não conformidades com causa, retrabalho como
 * nova etapa da mesma ordem e custo do erro (`Engine/ShopFloor::reworkCost`: material perdido + mão de obra + extras).
 */
class QualityService
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function checklists(int $ws): array
    {
        foreach (McCatalog::QUALITY_KINDS as $kind => [$name, $items]) {
            QualityChecklist::firstOrCreate(['workshop_id' => $ws, 'kind' => $kind], ['name' => $name, 'items' => $items]);
        }

        return QualityChecklist::where('workshop_id', $ws)->orderBy('id')->get()->map(fn ($c) => ['id' => $c->id, 'kind' => $c->kind, 'name' => $c->name, 'items' => $c->items, 'active' => $c->active])->all();
    }

    public function saveChecklist(WorkshopMember $m, int $id, array $d): QualityChecklist
    {
        $c = QualityChecklist::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $items = array_values(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 160), $d['items'] ?? []), fn ($x) => $x !== ''));
        if (! $items) {
            throw new TrackingException('empty_checklist', 'O checklist precisa de ao menos um item.', 422);
        }
        $c->update(['name' => $d['name'] ?? $c->name, 'items' => $items, 'active' => $d['active'] ?? $c->active]);
        $this->audit->log('marcenaria.quality_checklist_saved', $c, ['kind' => $c->kind], $m->user_id);

        return $c;
    }

    /** Registra a inspeção. Reprovada abre não conformidade automaticamente com os itens reprovados. */
    public function inspect(WorkshopMember $m, int $poId, array $d): array
    {
        $po = ProductionOrder::where('workshop_id', $m->workshop_id)->findOrFail($poId);
        $op = ! empty($d['operation_id']) ? ProductionOperation::where('production_order_id', $po->id)->findOrFail($d['operation_id']) : null;
        $pc = ! empty($d['piece_id']) ? ProductionPiece::where('production_order_id', $po->id)->findOrFail($d['piece_id']) : null;
        $results = array_values(array_map(fn ($r) => ['label' => mb_substr((string) $r['label'], 0, 160), 'ok' => (bool) $r['ok'], 'note' => isset($r['note']) ? mb_substr((string) $r['note'], 0, 300) : null], $d['results']));
        $passed = ! collect($results)->contains(fn ($r) => ! $r['ok']);

        return DB::transaction(function () use ($m, $po, $op, $pc, $d, $results, $passed) {
            $i = QualityInspection::create(['workshop_id' => $m->workshop_id, 'production_order_id' => $po->id, 'operation_id' => $op?->id, 'piece_id' => $pc?->id, 'kind' => $d['kind'],
                'results' => $results, 'passed' => $passed, 'user_id' => $m->user_id, 'created_at' => now()]);
            $nc = null;
            if (! $passed) {
                $failed = collect($results)->where('ok', false)->map(fn ($r) => $r['label'].($r['note'] ? " ({$r['note']})" : ''))->join('; ');
                $nc = $this->create($m, ['production_order_id' => $po->id, 'operation_id' => $op?->id, 'inspection_id' => $i->id, 'piece_id' => $pc?->id, 'cause' => $d['cause'] ?? 'other',
                    'severity' => $d['severity'] ?? 'medium', 'description' => 'Inspeção reprovada — '.(McCatalog::QUALITY_KINDS[$d['kind']][0] ?? $d['kind']).': '.$failed]);
            }
            $this->audit->log('marcenaria.quality_inspected', $i, ['passed' => $passed], $m->user_id);

            return ['inspection_id' => $i->id, 'passed' => $passed, 'nonconformity_id' => $nc?->id];
        });
    }

    public function create(WorkshopMember $m, array $d): Nonconformity
    {
        $po = ProductionOrder::where('workshop_id', $m->workshop_id)->findOrFail($d['production_order_id']);
        foreach (['operation_id' => ProductionOperation::class, 'piece_id' => ProductionPiece::class] as $k => $cls) {
            if (! empty($d[$k]) && ! $cls::where('production_order_id', $po->id)->whereKey($d[$k])->exists()) {
                throw new TrackingException('bad_ref', 'Etapa ou peça não é desta ordem.', 422);
            }
        }
        $nc = Nonconformity::create(['workshop_id' => $m->workshop_id, 'production_order_id' => $po->id, 'operation_id' => $d['operation_id'] ?? null, 'inspection_id' => $d['inspection_id'] ?? null,
            'piece_id' => $d['piece_id'] ?? null, 'cause' => $d['cause'], 'severity' => $d['severity'] ?? 'medium', 'description' => mb_substr($d['description'], 0, 1000),
            'scrap_piece' => (bool) ($d['scrap_piece'] ?? false), 'extra_cost_cents' => (int) ($d['extra_cost_cents'] ?? 0), 'user_id' => $m->user_id]);
        if ($nc->piece_id) {
            ProductionPiece::whereKey($nc->piece_id)->update(['status' => $nc->scrap_piece ? 'scrapped' : 'nonconforming']);
        }
        $this->recalc($nc);
        $this->audit->log('marcenaria.nc_opened', $nc, ['cause' => $nc->cause], $m->user_id);

        return $nc->refresh();
    }

    public function update(WorkshopMember $m, int $id, array $d): Nonconformity
    {
        $nc = Nonconformity::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($nc->status === 'closed') {
            throw new TrackingException('nc_closed', 'Não conformidade encerrada.', 409);
        }
        $nc->update(array_intersect_key($d, array_flip(['cause', 'severity', 'description', 'scrap_piece', 'extra_cost_cents'])));
        if ($nc->piece_id && array_key_exists('scrap_piece', $d)) {
            ProductionPiece::whereKey($nc->piece_id)->update(['status' => $nc->scrap_piece ? 'scrapped' : 'nonconforming']);
        }
        $this->recalc($nc);
        $this->audit->log('marcenaria.nc_updated', $nc, array_keys($d), $m->user_id);

        return $nc->refresh();
    }

    /** Custo do erro: peça perdida (pela chapa física ou pelo preço do catálogo), minutos do retrabalho × custo/hora da máquina e extras. */
    public function recalc(?Nonconformity $nc): void
    {
        if (! $nc) {
            return;
        }
        $area = $sheetArea = $sheetCost = $m2 = null;
        if ($nc->scrap_piece && $nc->piece_id && ($pc = ProductionPiece::find($nc->piece_id))) {
            $area = $pc->length_mm * $pc->width_mm;
            $s = $pc->sheet_id ? Sheet::find($pc->sheet_id) : null;
            if ($s && $s->cost_cents !== null) {
                [$sheetArea, $sheetCost] = [$s->length_mm * $s->width_mm, (int) $s->cost_cents];
            } elseif ($pc->material_id && ($price = MaterialPrice::where('workshop_id', $nc->workshop_id)->where('material_id', $pc->material_id)->first())) {
                $mat = Material::find($pc->material_id);
                if ($price->price_sheet_cents !== null && $mat?->sheet_length_mm && $mat?->sheet_width_mm) {
                    [$sheetArea, $sheetCost] = [$mat->sheet_length_mm * $mat->sheet_width_mm, (int) $price->price_sheet_cents];
                } else {
                    $m2 = $price->price_m2_cents !== null ? (int) $price->price_m2_cents : null;
                }
            }
        }
        $op = $nc->rework_operation_id ? ProductionOperation::find($nc->rework_operation_id) : null;
        $minutes = (int) ($op?->actual_minutes ?? 0);
        $rate = $op?->work_center_id ? WorkCenter::whereKey($op->work_center_id)->value('hourly_cost_cents') : null;
        $c = ShopFloor::reworkCost($area, $sheetArea, $sheetCost, $m2, $minutes, $rate !== null ? (int) $rate : null, (int) $nc->extra_cost_cents);
        $nc->update(['material_cost_cents' => $c['material'], 'labor_minutes' => $minutes, 'labor_cost_cents' => $c['labor'], 'total_cost_cents' => $c['total'], 'cost_complete' => $c['complete']]);
    }

    /** Ordem de retrabalho: nova etapa na mesma ordem de produção, ligada à não conformidade. */
    public function rework(WorkshopMember $m, int $id, array $d): ProductionOperation
    {
        $nc = Nonconformity::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($nc->status !== 'open') {
            throw new TrackingException('nc_not_open', $nc->rework_operation_id ? 'O retrabalho já foi aberto.' : 'Não conformidade encerrada.', 409);
        }
        if (! empty($d['work_center_id']) && ! WorkCenter::where('workshop_id', $m->workshop_id)->whereKey($d['work_center_id'])->exists()) {
            throw new TrackingException('center_not_found', 'Máquina ou estação não encontrada.', 422);
        }

        return DB::transaction(function () use ($m, $nc, $d) {
            $op = ProductionOperation::create(['workshop_id' => $m->workshop_id, 'production_order_id' => $nc->production_order_id, 'name' => mb_substr('Retrabalho '.$nc->code.' — '.($d['name'] ?? (McCatalog::NC_CAUSES[$nc->cause] ?? '')), 0, 60),
                'position' => (int) ProductionOperation::where('production_order_id', $nc->production_order_id)->max('position') + 10, 'is_rework' => true, 'nonconformity_id' => $nc->id,
                'work_center_id' => $d['work_center_id'] ?? null, 'estimated_minutes' => $d['estimated_minutes'] ?? null, 'assigned_user_id' => $d['assigned_user_id'] ?? null,
                'depends_on' => [], 'checklist' => [['label' => 'Defeito corrigido e conferido', 'done' => false]]]);
            $nc->update(['status' => 'rework', 'rework_operation_id' => $op->id]);
            $this->audit->log('marcenaria.nc_rework', $nc, ['operation' => $op->id], $m->user_id);

            return $op;
        });
    }

    public function close(WorkshopMember $m, int $id, string $resolution): Nonconformity
    {
        $nc = Nonconformity::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($nc->status === 'closed') {
            return $nc;
        }
        if ($nc->rework_operation_id && ! ProductionOperation::whereKey($nc->rework_operation_id)->whereIn('status', ['done', 'skipped'])->exists()) {
            throw new TrackingException('rework_open', 'Conclua a etapa de retrabalho antes de encerrar.', 422);
        }
        $this->recalc($nc);
        $nc->update(['status' => 'closed', 'resolution' => mb_substr($resolution, 0, 1000), 'closed_by' => $m->user_id, 'closed_at' => now()]);
        if ($nc->piece_id && ! $nc->scrap_piece) {
            ProductionPiece::whereKey($nc->piece_id)->where('status', 'nonconforming')->update(['status' => 'ok']);
        }
        $this->audit->log('marcenaria.nc_closed', $nc, [], $m->user_id);

        return $nc;
    }

    public function list(WorkshopMember $m, array $f): array
    {
        $cost = $m->can('costs.view');
        $list = Nonconformity::where('workshop_id', $m->workshop_id)->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['cause'] ?? null, fn ($q, $v) => $q->where('cause', $v))->orderByDesc('id')->limit(500)->get();
        $pos = ProductionOrder::whereIn('id', $list->pluck('production_order_id'))->pluck('code', 'id');
        $pieces = ProductionPiece::whereIn('id', $list->pluck('piece_id')->filter())->get(['id', 'uid', 'name'])->keyBy('id');
        $ops = ProductionOperation::whereIn('id', $list->pluck('operation_id')->merge($list->pluck('rework_operation_id'))->filter())->get(['id', 'name', 'status'])->keyBy('id');

        return $list->map(fn ($n) => ['id' => $n->id, 'code' => $n->code, 'production_order_id' => $n->production_order_id, 'order' => $pos[$n->production_order_id] ?? null,
            'cause' => $n->cause, 'cause_label' => McCatalog::NC_CAUSES[$n->cause] ?? $n->cause, 'severity' => $n->severity, 'description' => $n->description, 'status' => $n->status,
            'scrap_piece' => $n->scrap_piece, 'piece' => ($p = $pieces[$n->piece_id] ?? null) ? ['id' => $p->id, 'uid' => $p->uid, 'name' => $p->name] : null,
            'operation' => ($o = $ops[$n->operation_id] ?? null) ? $o->name : null, 'rework' => ($r = $ops[$n->rework_operation_id] ?? null) ? ['id' => $r->id, 'status' => $r->status] : null,
            'resolution' => $n->resolution, 'created_at' => $n->created_at?->toIso8601String(), 'closed_at' => $n->closed_at?->toIso8601String(), 'labor_minutes' => (int) $n->labor_minutes]
            + ($cost ? ['material_cost_cents' => (int) $n->material_cost_cents, 'labor_cost_cents' => (int) $n->labor_cost_cents, 'extra_cost_cents' => (int) $n->extra_cost_cents,
                'total_cost_cents' => (int) $n->total_cost_cents, 'cost_complete' => $n->cost_complete] : []))->values()->all();
    }

    /** Causas recorrentes (Pareto), custo dos erros e aprovação das inspeções no período. */
    public function report(WorkshopMember $m, string $from, string $to): array
    {
        $ncs = Nonconformity::where('workshop_id', $m->workshop_id)->whereBetween('created_at', [$from, $to.' 23:59:59'])->get();
        $ins = QualityInspection::where('workshop_id', $m->workshop_id)->whereBetween('created_at', [$from, $to.' 23:59:59'])->selectRaw('kind, count(*) as n, sum(case when passed then 1 else 0 end) as ok')->groupBy('kind')->get();
        $cost = $m->can('costs.view');
        $pareto = array_map(fn ($r) => ['label' => McCatalog::NC_CAUSES[$r['cause']] ?? $r['cause']] + ($cost ? $r : array_diff_key($r, ['cost_cents' => 1])),
            $ncs->isEmpty() ? [] : ShopFloor::pareto($ncs->map(fn ($n) => ['cause' => $n->cause, 'cost' => (int) $n->total_cost_cents])->all()));

        return ['from' => $from, 'to' => $to, 'count' => $ncs->count(), 'open' => $ncs->where('status', '!=', 'closed')->count(), 'scrapped' => $ncs->where('scrap_piece', true)->count(),
            'total_cost_cents' => $cost ? (int) $ncs->sum('total_cost_cents') : null, 'cost_incomplete' => $cost ? $ncs->where('cost_complete', false)->count() : null, 'pareto' => $pareto,
            'inspections' => $ins->map(fn ($i) => ['kind' => $i->kind, 'label' => McCatalog::QUALITY_KINDS[$i->kind][0] ?? $i->kind, 'count' => (int) $i->n, 'passed' => (int) $i->ok,
                'pass_pct' => $i->n ? round($i->ok * 100 / $i->n, 1) : null])->values()->all()];
    }
}
