<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\SheetCosting;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\CuttingSheet;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\MaterialPrice;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\SheetEvent;
use App\Domains\Marcenaria\Models\StockCount;
use App\Domains\Marcenaria\Models\StockCountItem;
use App\Domains\Marcenaria\Models\Warehouse;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Chapas individuais, sobras e inventário (ADR-076, seções 17 e 18).
 * - Chapa só muda de situação por aqui (com histórico); o saldo agregado de mc_inventory acompanha (entra ao cadastrar,
 *   sai ao danificar/descartar; o consumo do plano de corte continua baixando como antes).
 * - Reserva exclusiva: troca de situação com a linha travada — a mesma chapa nunca fica com dois projetos.
 * - Custo: sobra recebe a fração da chapa pela área (SheetCosting::split) e o projeto fica com o resto; sem dobrar custo.
 */
class StockService
{
    public const SHEET_STATUSES = ['available' => 'Disponível', 'reserved' => 'Reservada', 'cutting' => 'Em corte', 'partial' => 'Parcialmente utilizada',
        'offcuts' => 'Transformada em sobras', 'consumed' => 'Consumida', 'damaged' => 'Danificada', 'discarded' => 'Descartada'];

    public function __construct(private readonly OperationsService $ops, private readonly AuditLogger $audit) {}

    private function event(array $d): void
    {
        SheetEvent::create($d + ['created_at' => now()]);
    }

    private function warehouse(int $workshopId, ?int $id): int
    {
        if ($id) {
            Warehouse::where('workshop_id', $workshopId)->findOrFail($id);

            return $id;
        }

        return ErpSetup::defaultWarehouseId($workshopId);
    }

    public function sheetArray(Sheet $s, $projects = null): array
    {
        return ['id' => $s->id, 'code' => $s->code, 'material_id' => $s->material_id, 'material' => $s->material?->name, 'manufacturer' => $s->manufacturer, 'color' => $s->color,
            'thickness_mm' => $s->thickness_mm, 'length_mm' => $s->length_mm, 'width_mm' => $s->width_mm, 'area_m2' => round($s->length_mm * $s->width_mm / 1_000_000, 3), 'grain' => $s->grain,
            'lot' => $s->lot, 'cost_cents' => $s->cost_cents, 'consumed_cost_cents' => $s->consumed_cost_cents, 'warehouse_id' => $s->warehouse_id, 'location' => $s->location,
            'status' => $s->status, 'status_label' => self::SHEET_STATUSES[$s->status] ?? $s->status, 'reserved_project_id' => $s->reserved_project_id,
            'reserved_project' => $s->reserved_project_id ? ($projects[$s->reserved_project_id] ?? null) : null, 'reserved_at' => $s->reserved_at?->toIso8601String(), 'notes' => $s->notes];
    }

    public function sheets(int $workshopId, array $f, bool $costs): array
    {
        $q = Sheet::where('workshop_id', $workshopId)->with('material:id,name')
            ->when($f['material_id'] ?? null, fn ($q, $v) => $q->where('material_id', $v))->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))
            ->when($f['status'] ?? null, fn ($q, $v) => $q->where('status', $v), fn ($q) => $q->whereIn('status', ['available', 'reserved', 'cutting', 'partial']))
            ->when(($f['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->where('code', strtoupper($f['q']))->orWhere('lot', $f['q'])))
            ->orderBy('material_id')->orderBy('id')->limit(1000)->get();
        $projects = Project::whereIn('id', $q->pluck('reserved_project_id')->filter()->unique())->pluck('title', 'id');
        $list = $q->map(function ($s) use ($projects, $costs) {
            $a = $this->sheetArray($s, $projects);

            return $costs ? $a : array_diff_key($a, ['cost_cents' => 1, 'consumed_cost_cents' => 1]);
        })->values()->all();
        $summary = Sheet::where('workshop_id', $workshopId)->whereIn('status', ['available', 'reserved'])->selectRaw('material_id, status, count(*) as n')
            ->groupBy('material_id', 'status')->get()->groupBy('material_id')->map(fn ($g, $mid) => ['material_id' => (int) $mid, 'material' => Material::whereKey($mid)->value('name'),
                'available' => (int) ($g->firstWhere('status', 'available')?->n ?? 0), 'reserved' => (int) ($g->firstWhere('status', 'reserved')?->n ?? 0)])->values()->all();

        return ['sheets' => $list, 'summary' => $summary, 'statuses' => self::SHEET_STATUSES];
    }

    /** Entrada de chapas (manual ou pelo recebimento de compra): uma linha por chapa, saldo do material entra junto. */
    public function createSheets(int $workshopId, array $d, int $userId, ?int $receiptId = null): array
    {
        $m = Material::where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId))->findOrFail((int) $d['material_id']);
        $n = (int) $d['quantity'];
        if ($n < 1 || $n > 500) {
            throw new TrackingException('invalid_quantity', 'De 1 a 500 chapas por vez.', 422);
        }
        $L = (int) ($d['length_mm'] ?? $m->sheet_length_mm);
        $W = (int) ($d['width_mm'] ?? $m->sheet_width_mm);
        $T = (int) ($d['thickness_mm'] ?? $m->thickness_mm);
        if ($L <= 0 || $W <= 0 || $T <= 0) {
            throw new TrackingException('no_sheet_size', 'Informe comprimento, largura e espessura (o material não tem medida cadastrada).', 422);
        }
        $wh = $this->warehouse($workshopId, $d['warehouse_id'] ?? null);

        return DB::transaction(function () use ($workshopId, $d, $userId, $receiptId, $m, $n, $L, $W, $T, $wh) {
            $ids = [];
            for ($i = 0; $i < $n; $i++) {
                $s = Sheet::create(['workshop_id' => $workshopId, 'material_id' => $m->id, 'manufacturer' => $d['manufacturer'] ?? $m->manufacturer, 'color' => $d['color'] ?? null,
                    'thickness_mm' => $T, 'length_mm' => max($L, $W), 'width_mm' => min($L, $W), 'grain' => $d['grain'] ?? $m->grain ?? 'none', 'lot' => $d['lot'] ?? null,
                    'cost_cents' => $d['cost_cents'] ?? null, 'warehouse_id' => $wh, 'location' => $d['location'] ?? null, 'status' => 'available', 'receipt_id' => $receiptId]);
                $this->event(['sheet_id' => $s->id, 'kind' => 'created', 'to_status' => 'available', 'to_warehouse_id' => $wh, 'note' => $receiptId ? 'Recebimento de compra' : ($d['note'] ?? 'Entrada manual'), 'user_id' => $userId]);
                $ids[] = $s->id;
            }
            if (! $receiptId) { // no recebimento, a entrada no saldo é feita pelo próprio recebimento
                $this->ops->move($workshopId, 'material', $m->id, 'in', $n, 'Entrada de '.$n.' chapa(s)', $userId, 'sheets');
            }

            return $ids;
        });
    }

    /** Reserva exclusiva: por chapas escolhidas ou N chapas do material (as mais antigas primeiro). */
    public function reserve(WorkshopMember $m, int $projectId, ?array $sheetIds, ?int $materialId, ?int $quantity): array
    {
        $p = Project::where('workshop_id', $m->workshop_id)->findOrFail($projectId);

        return DB::transaction(function () use ($m, $p, $sheetIds, $materialId, $quantity) {
            if ($sheetIds) {
                $sheets = Sheet::where('workshop_id', $m->workshop_id)->whereIn('id', $sheetIds)->lockForUpdate()->get();
                if ($sheets->count() !== count(array_unique($sheetIds))) {
                    throw new TrackingException('not_found', 'Chapa não encontrada.', 404);
                }
            } else {
                $sheets = Sheet::where('workshop_id', $m->workshop_id)->where('material_id', $materialId)->where('status', 'available')->orderBy('id')->limit(max(1, (int) $quantity))->lockForUpdate()->get();
                if ($sheets->count() < (int) $quantity) {
                    throw new TrackingException('not_enough_sheets', "Só há {$sheets->count()} chapa(s) disponível(is) deste material.", 422);
                }
            }
            foreach ($sheets as $s) {
                if ($s->status === 'reserved' && $s->reserved_project_id === $p->id) {
                    continue;
                }
                if ($s->status !== 'available') {
                    $other = $s->reserved_project_id ? Project::whereKey($s->reserved_project_id)->value('title') : null;
                    throw new TrackingException('sheet_unavailable', "A chapa {$s->code} não está disponível".($other ? " (reservada para “{$other}”)" : " ({$s->status})").'.', 409);
                }
                $s->update(['status' => 'reserved', 'reserved_project_id' => $p->id, 'reserved_by' => $m->user_id, 'reserved_at' => now()]);
                $this->event(['sheet_id' => $s->id, 'kind' => 'reserved', 'from_status' => 'available', 'to_status' => 'reserved', 'project_id' => $p->id, 'user_id' => $m->user_id]);
            }
            $this->audit->log('marcenaria.sheets_reserved', $p, ['sheets' => $sheets->pluck('code')->all()], $m->user_id);

            return $sheets->pluck('id')->all();
        });
    }

    public function release(WorkshopMember $m, int $sheetId): void
    {
        DB::transaction(function () use ($m, $sheetId) {
            $s = Sheet::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($sheetId);
            if ($s->status !== 'reserved') {
                throw new TrackingException('not_reserved', 'Esta chapa não está reservada.', 422);
            }
            $this->event(['sheet_id' => $s->id, 'kind' => 'released', 'from_status' => 'reserved', 'to_status' => 'available', 'project_id' => $s->reserved_project_id, 'user_id' => $m->user_id]);
            $s->update(['status' => 'available', 'reserved_project_id' => null, 'reserved_by' => null, 'reserved_at' => null]);
        });
    }

    /** Danificada ou descartada (sai do saldo) — ou de volta a disponível (reparo). Exige motivo. */
    public function setStatus(WorkshopMember $m, int $sheetId, string $status, string $note): Sheet
    {
        if (! in_array($status, ['damaged', 'discarded', 'available'], true) || mb_strlen(trim($note)) < 3) {
            throw new TrackingException('invalid', 'Escolha a situação e explique o motivo.', 422);
        }

        return DB::transaction(function () use ($m, $sheetId, $status, $note) {
            $s = Sheet::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($sheetId);
            $from = $s->status;
            if (in_array($from, ['consumed', 'offcuts', 'discarded', 'cutting'], true) || $from === $status) {
                throw new TrackingException('invalid_transition', 'Esta chapa não pode mudar para essa situação.', 422);
            }
            if ($status === 'available' && $from !== 'damaged') {
                throw new TrackingException('invalid_transition', 'Só chapa danificada volta a ficar disponível.', 422);
            }
            $wasCounted = in_array($from, ['available', 'reserved'], true);
            $s->update(['status' => $status, 'reserved_project_id' => null, 'reserved_at' => null]);
            if ($wasCounted && $status !== 'available') {
                $this->ops->move($m->workshop_id, 'material', $s->material_id, 'out', 1, "Chapa {$s->code}: ".mb_substr($note, 0, 120), $m->user_id, 'sheet', $s->id);
            } elseif ($status === 'available' && $from === 'damaged') {
                $this->ops->move($m->workshop_id, 'material', $s->material_id, 'in', 1, "Chapa {$s->code} recuperada", $m->user_id, 'sheet', $s->id);
            }
            $this->event(['sheet_id' => $s->id, 'kind' => $status, 'from_status' => $from, 'to_status' => $status, 'note' => mb_substr($note, 0, 300), 'user_id' => $m->user_id]);

            return $s;
        });
    }

    /** Transferência entre depósitos (chapa ou sobra). */
    public function transfer(WorkshopMember $m, string $type, int $id, ?int $warehouseId, ?string $location): void
    {
        $wh = $this->warehouse($m->workshop_id, $warehouseId);
        $model = $type === 'sheet' ? Sheet::class : Offcut::class;
        $x = $model::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $this->event([$type === 'sheet' ? 'sheet_id' : 'offcut_id' => $x->id, 'kind' => 'transferred', 'from_warehouse_id' => $x->warehouse_id, 'to_warehouse_id' => $wh,
            'note' => $location ? "Local: {$location}" : null, 'user_id' => $m->user_id]);
        $x->update(['warehouse_id' => $wh, 'location' => $location ?? $x->location]);
    }

    /**
     * Plano finalizado (chamado dentro da transação do ProductionService::finalize): liga cada chapa nova do plano a uma
     * chapa física (a reservada para o projeto primeiro, senão a mais antiga disponível) e rateia o custo com as sobras.
     * Material sem chapas cadastradas individualmente segue só no saldo agregado; sobra recebe custo pelo preço do catálogo.
     *
     * @param  array<int, list<Offcut>>  $offcutsBySheet  id da CuttingSheet => sobras criadas dela
     */
    public function attachPlan(CuttingPlan $plan, Project $p, array $offcutsBySheet, int $userId): array
    {
        $warn = [];
        foreach (CuttingSheet::where('cutting_plan_id', $plan->id)->orderBy('index')->get() as $cs) {
            if ($cs->offcut_id) {
                Offcut::whereKey($cs->offcut_id)->update(['used_plan_id' => $plan->id]);
                SheetEvent::create(['offcut_id' => $cs->offcut_id, 'kind' => 'used', 'to_status' => 'used', 'project_id' => $p->id, 'user_id' => $userId, 'created_at' => now()]);

                continue;
            }
            $offcuts = $offcutsBySheet[$cs->id] ?? [];
            $tracked = Sheet::where('workshop_id', $p->workshop_id)->where('material_id', $cs->material_id)->exists();
            $sheet = null;
            if ($tracked) {
                $sheet = Sheet::where('workshop_id', $p->workshop_id)->where('material_id', $cs->material_id)->where('status', 'reserved')->where('reserved_project_id', $p->id)->orderBy('id')->lockForUpdate()->first()
                    ?? Sheet::where('workshop_id', $p->workshop_id)->where('material_id', $cs->material_id)->where('status', 'available')->orderBy('id')->lockForUpdate()->first();
                if (! $sheet) {
                    $warn[] = "Sem chapa física disponível de ".(Material::whereKey($cs->material_id)->value('name') ?? 'material')." para a chapa {$cs->index} do plano.";
                }
            }
            $cost = $sheet?->cost_cents;
            $area = $sheet ? $sheet->length_mm * $sheet->width_mm : $cs->length_mm * $cs->width_mm;
            if ($cost === null) {
                $price = MaterialPrice::where('workshop_id', $p->workshop_id)->where('material_id', $cs->material_id)->orderByDesc('price_updated_at')->first();
                $cost = $price?->price_sheet_cents ?? ($price?->price_m2_cents !== null ? intdiv($area * $price->price_m2_cents + 999_999, 1_000_000) : null);
            }
            if ($cost !== null && $offcuts) {
                $split = SheetCosting::split((int) $cost, $area, array_map(fn ($o) => $o->length_mm * $o->width_mm, $offcuts));
                foreach ($offcuts as $i => $o) {
                    $o->update(['cost_cents' => $split['offcuts'][$i], 'source_project_id' => $p->id, 'source_sheet_id' => $sheet?->id, 'grain' => $sheet?->grain ?? 'none', 'warehouse_id' => $sheet?->warehouse_id]);
                }
                $consumed = $split['consumed'];
            } else {
                foreach ($offcuts as $o) {
                    $o->update(['source_project_id' => $p->id, 'source_sheet_id' => $sheet?->id, 'grain' => $sheet?->grain ?? 'none', 'warehouse_id' => $sheet?->warehouse_id]);
                }
                $consumed = $cost;
            }
            if ($sheet) {
                $from = $sheet->status;
                $sheet->update(['status' => 'cutting', 'cutting_sheet_id' => $cs->id, 'consumed_cost_cents' => $consumed, 'reserved_project_id' => $p->id]);
                $this->event(['sheet_id' => $sheet->id, 'kind' => 'cutting', 'from_status' => $from, 'to_status' => 'cutting', 'project_id' => $p->id, 'note' => "Plano #{$plan->id}, chapa {$cs->index}", 'user_id' => $userId]);
            }
        }

        return $warn;
    }

    /** Corte concluído: chapas em corte do projeto viram "transformada em sobras" (se gerou sobra) ou "consumida". */
    public function finishCutting(int $workshopId, int $projectId, ?int $userId): int
    {
        $n = 0;
        foreach (Sheet::where('workshop_id', $workshopId)->where('reserved_project_id', $projectId)->where('status', 'cutting')->get() as $s) {
            $to = Offcut::where('source_sheet_id', $s->id)->exists() ? 'offcuts' : 'consumed';
            $s->update(['status' => $to]);
            $this->event(['sheet_id' => $s->id, 'kind' => $to, 'from_status' => 'cutting', 'to_status' => $to, 'project_id' => $projectId, 'user_id' => $userId]);
            $n++;
        }

        return $n;
    }

    // ------------------------------------------------------------------ sobras

    public function offcuts(int $workshopId, array $f, bool $costs): array
    {
        $list = Offcut::where('workshop_id', $workshopId)->with('material:id,name')
            ->when($f['status'] ?? 'available', fn ($q, $s) => $q->where('status', $s))->when($f['material_id'] ?? null, fn ($q, $v) => $q->where('material_id', $v))
            ->when($f['warehouse_id'] ?? null, fn ($q, $v) => $q->where('warehouse_id', $v))->orderByDesc('id')->limit(1000)->get();
        $projects = Project::whereIn('id', $list->pluck('source_project_id')->filter()->unique())->pluck('title', 'id');

        return $list->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'material_id' => $o->material_id, 'material' => $o->material?->name, 'length_mm' => $o->length_mm, 'width_mm' => $o->width_mm,
            'thickness_mm' => $o->thickness_mm, 'area_m2' => round($o->length_mm * $o->width_mm / 1_000_000, 3), 'grain' => $o->grain, 'warehouse_id' => $o->warehouse_id, 'location' => $o->location,
            'status' => $o->status, 'condition' => $o->condition, 'source_project' => $projects[$o->source_project_id] ?? null, 'created_at' => $o->created_at?->toIso8601String(),
            'marketplace_listed' => (bool) $o->marketplace_listed, 'price_cents' => $o->price_cents] + ($costs ? ['cost_cents' => $o->cost_cents] : []))->values()->all();
    }

    public function updateOffcut(WorkshopMember $m, int $id, array $d): Offcut
    {
        $o = Offcut::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ((array_key_exists('price_cents', $d) || ! empty($d['marketplace_listed'])) && ! $m->can('prices.edit')) {
            throw new TrackingException('price_locked', 'Seu acesso não permite dar preço ou anunciar a sobra.', 403);
        }
        if (! empty($d['marketplace_listed']) && empty($d['price_cents'] ?? $o->price_cents)) {
            throw new TrackingException('price_required', 'Informe o preço para anunciar a sobra.', 422);
        }
        $o->update(array_intersect_key($d, array_flip(['condition', 'location', 'marketplace_listed', 'price_cents'])));

        return $o;
    }

    public function discardOffcut(WorkshopMember $m, int $id, string $reason): void
    {
        $o = Offcut::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($o->status !== 'available') {
            throw new TrackingException('invalid', 'Só sobra disponível pode ser descartada.', 422);
        }
        $o->update(['status' => 'discarded', 'discarded_at' => now(), 'discard_reason' => mb_substr($reason, 0, 300), 'marketplace_listed' => false]);
        $this->event(['offcut_id' => $o->id, 'kind' => 'discarded', 'from_status' => 'available', 'to_status' => 'discarded', 'note' => mb_substr($reason, 0, 300), 'user_id' => $m->user_id]);
        $this->audit->log('marcenaria.offcut_discarded', $o, ['reason' => $reason], $m->user_id);
    }

    /** Indicadores de reaproveitamento no período: área reaproveitada, material novo evitado e custo das sobras. */
    public function savings(int $workshopId, string $from, string $to): array
    {
        $used = Offcut::where('workshop_id', $workshopId)->where('status', 'used')->whereNotNull('used_plan_id')->whereBetween('updated_at', [$from.' 00:00:00', $to.' 23:59:59'])->get();
        $prices = MaterialPrice::where('workshop_id', $workshopId)->get()->groupBy('material_id')->map->sortByDesc('price_updated_at')->map->first();
        $mats = Material::whereIn('id', $used->pluck('material_id')->unique())->get()->keyBy('id');
        $avoided = 0;
        $cost = 0;
        $area = 0;
        $unpriced = 0;
        foreach ($used as $o) {
            $a = $o->length_mm * $o->width_mm;
            $p = $prices[$o->material_id] ?? null;
            $m2 = $p?->price_m2_cents ?? (($p?->price_sheet_cents !== null && ($mats[$o->material_id]->sheet_length_mm ?? 0) > 0)
                ? intdiv($p->price_sheet_cents * 1_000_000, $mats[$o->material_id]->sheet_length_mm * $mats[$o->material_id]->sheet_width_mm) : null);
            if ($m2 === null) {
                $unpriced++;

                continue;
            }
            $s = SheetCosting::savings($a, $m2, (int) ($o->cost_cents ?? 0));
            $avoided += $s['avoided_cents'];
            $cost += (int) ($o->cost_cents ?? 0);
            $area += $a;
        }
        $avail = Offcut::where('workshop_id', $workshopId)->where('status', 'available');

        return ['reused_count' => $used->count(), 'reused_area_m2' => round($area / 1_000_000, 2), 'avoided_cents' => $avoided, 'offcut_cost_cents' => $cost, 'net_savings_cents' => $avoided - $cost,
            'unpriced' => $unpriced, 'available_count' => (clone $avail)->count(), 'available_area_m2' => round((int) (clone $avail)->selectRaw('coalesce(sum(length_mm * width_mm), 0) as a')->value('a') / 1_000_000, 2),
            'available_cost_cents' => (int) (clone $avail)->sum('cost_cents')];
    }

    // ------------------------------------------------------------------ inventário

    public function openCount(WorkshopMember $m, ?int $warehouseId, ?string $note): StockCount
    {
        $wh = $this->warehouse($m->workshop_id, $warehouseId);
        if (StockCount::where('workshop_id', $m->workshop_id)->where('warehouse_id', $wh)->where('status', 'open')->exists()) {
            throw new TrackingException('count_open', 'Já há uma contagem aberta neste depósito.', 422);
        }

        return DB::transaction(function () use ($m, $wh, $note) {
            $c = StockCount::create(['workshop_id' => $m->workshop_id, 'warehouse_id' => $wh, 'status' => 'open', 'note' => $note, 'opened_by' => $m->user_id]);
            foreach (Inventory::where('workshop_id', $m->workshop_id)->where('warehouse_id', $wh)->get() as $i) {
                StockCountItem::create(['count_id' => $c->id, 'inventory_id' => $i->id, 'expected' => $i->quantity]);
            }

            return $c;
        });
    }

    public function countArray(StockCount $c, bool $costs): array
    {
        $items = StockCountItem::where('count_id', $c->id)->get();
        $inv = Inventory::whereIn('id', $items->pluck('inventory_id'))->get()->keyBy('id');
        $names = $this->ops->stock($c->workshop_id);
        $byId = collect($names)->keyBy('id');

        return ['id' => $c->id, 'warehouse_id' => $c->warehouse_id, 'status' => $c->status, 'note' => $c->note, 'created_at' => $c->created_at?->toIso8601String(), 'closed_at' => $c->closed_at?->toIso8601String(),
            'items' => $items->map(fn ($i) => ['id' => $i->id, 'inventory_id' => $i->inventory_id, 'name' => $byId[$i->inventory_id]['name'] ?? '—', 'unit' => $inv[$i->inventory_id]->unit ?? '',
                'expected' => $i->expected, 'current' => (float) ($inv[$i->inventory_id]->quantity ?? 0), 'counted' => $i->counted,
                'difference' => $i->counted === null ? null : round($i->counted - (float) ($inv[$i->inventory_id]->quantity ?? 0), 3),
                'value_cents' => $costs && $i->counted !== null && ($inv[$i->inventory_id]->avg_cost_cents ?? null) !== null
                    ? (int) round(($i->counted - (float) $inv[$i->inventory_id]->quantity) * $inv[$i->inventory_id]->avg_cost_cents) : null])->values()->all()];
    }

    public function setCounts(WorkshopMember $m, int $countId, array $rows): void
    {
        $c = StockCount::where('workshop_id', $m->workshop_id)->where('status', 'open')->findOrFail($countId);
        foreach ($rows as $r) {
            StockCountItem::where('count_id', $c->id)->whereKey((int) $r['id'])->update(['counted' => $r['counted'] === null ? null : round((float) $r['counted'], 3)]);
        }
    }

    /** Fecha a contagem: ajusta o saldo para o contado (diferença sobre o saldo ATUAL, que pode ter mudado durante a contagem). */
    public function closeCount(WorkshopMember $m, int $countId): array
    {
        return DB::transaction(function () use ($m, $countId) {
            $c = StockCount::where('workshop_id', $m->workshop_id)->where('status', 'open')->lockForUpdate()->findOrFail($countId);
            $adj = 0;
            foreach (StockCountItem::where('count_id', $c->id)->whereNotNull('counted')->get() as $i) {
                $inv = Inventory::find($i->inventory_id);
                if ($inv && abs((float) $inv->quantity - $i->counted) > 0.0005) {
                    $this->ops->move($m->workshop_id, $inv->item_type, (int) $inv->item_id, 'adjust', (float) $i->counted, "Inventário #{$c->id}", $m->user_id, 'stock_count', $c->id);
                    $adj++;
                }
            }
            $c->update(['status' => 'closed', 'closed_by' => $m->user_id, 'closed_at' => now()]);
            $this->audit->log('marcenaria.stock_count_closed', $c, ['adjusted' => $adj], $m->user_id);

            return ['adjusted' => $adj];
        });
    }
}
