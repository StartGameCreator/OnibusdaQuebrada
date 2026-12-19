<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Marcenaria\Engine\Mrp;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\CuttingSheet;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\PurchaseOrderItem;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\Vendor;
use App\Domains\Marcenaria\Models\VendorPrice;
use App\Domains\Marcenaria\Models\WorkshopMember;

/**
 * MRP (ADR-077, seção 21), calculado na hora a partir do que já existe — sem tabela própria e sem cálculo paralelo de peças:
 * chapas vêm do plano de corte do projeto (motor de engenharia) e ferragens do resultado da versão atual, mapeadas pela
 * `engine_key` do item da marcenaria (o mesmo caminho da baixa em `OperationsService::consumeHardware`).
 *
 * Demanda: pedidos aguardando pagamento ou pagos (chapas + ferragens) e em produção (só chapas, enquanto o plano não for
 * final — no plano final as chapas já saíram do estoque). Data da necessidade: início programado da separação de materiais,
 * senão início da ordem, senão prazo, senão hoje. Suprimento: saldo, reservas de chapas, pedidos de compra aprovados/enviados
 * pela data prevista, prazo do último fornecedor.
 */
class MrpService
{
    public function run(int $ws): array
    {
        $today = today()->toDateString();
        $orders = Order::where('workshop_id', $ws)->whereIn('status', ['awaiting_payment', 'paid', 'in_production', 'finishing'])->whereNotNull('project_id')->with('project.currentVersion')->get();
        $pos = ProductionOrder::whereIn('order_id', $orders->pluck('id'))->get()->keyBy('order_id');
        $pickDates = ProductionOperation::whereIn('production_order_id', $pos->pluck('id'))->whereHas('type', fn ($q) => $q->where('key', 'material_pick'))->pluck('planned_start', 'production_order_id');
        $hwItems = HardwareItem::where('workshop_id', $ws)->whereNotNull('engine_key')->get()->keyBy('engine_key');
        $demands = [];
        $warnings = [];
        foreach ($orders as $o) {
            $p = $o->project;
            if (! $p) {
                continue;
            }
            $po = $pos[$o->id] ?? null;
            $date = ($po && isset($pickDates[$po->id]) ? substr((string) $pickDates[$po->id], 0, 10) : null) ?? $po?->planned_start?->toDateString() ?? $po?->due_on?->toDateString() ?? $today;
            $date = max($date, $today);
            $ref = ['ref' => $po?->code ?? $o->code, 'order' => $o->code, 'project_id' => $p->id, 'project' => $p->title, 'firm' => $o->status !== 'awaiting_payment', 'date' => $date];
            $plan = CuttingPlan::where('project_version_id', $p->current_version_id)->orderByRaw("CASE WHEN status = 'final' THEN 0 ELSE 1 END")->orderByDesc('id')->first();
            if (! $plan) {
                $warnings[] = "{$ref['ref']} ({$p->title}): sem plano de corte, a necessidade de chapas não foi calculada.";
            } elseif ($plan->status !== 'final') {
                foreach (CuttingSheet::where('cutting_plan_id', $plan->id)->whereNull('offcut_id')->selectRaw('material_id, count(*) as n')->groupBy('material_id')->pluck('n', 'material_id') as $mid => $n) {
                    $demands['material:'.$mid][] = $ref + ['qty' => (float) $n];
                }
            }
            if (in_array($o->status, ['awaiting_payment', 'paid'], true)) {
                foreach ($p->currentVersion?->snapshot['result']['hardware'] ?? [] as $h) {
                    if ($item = $hwItems[$h['key']] ?? null) {
                        $demands['hardware:'.$item->id][] = $ref + ['qty' => (float) $h['quantity']];
                    }
                }
            }
        }
        $reserved = Sheet::where('workshop_id', $ws)->where('status', 'reserved')->selectRaw('material_id, reserved_project_id, count(*) as n')->groupBy('material_id', 'reserved_project_id')->get();
        $open = PurchaseOrderItem::query()->join('mc_purchase_orders as po', 'po.id', '=', 'mc_purchase_order_items.purchase_order_id')->where('po.workshop_id', $ws)
            ->whereIn('po.status', ['approved', 'sent', 'partial'])->get(['mc_purchase_order_items.*', 'po.code as po_code', 'po.expected_on', 'po.vendor_id as po_vendor']);
        $pendingApproval = PurchaseOrderItem::query()->join('mc_purchase_orders as po', 'po.id', '=', 'mc_purchase_order_items.purchase_order_id')->where('po.workshop_id', $ws)
            ->where('po.status', 'pending_approval')->selectRaw("mc_purchase_order_items.item_type || ':' || mc_purchase_order_items.item_id as k, sum(mc_purchase_order_items.quantity) as q")
            ->groupBy('mc_purchase_order_items.item_type', 'mc_purchase_order_items.item_id')->pluck('q', 'k');
        $items = [];
        foreach ($demands as $key => $list) {
            [$type, $id] = explode(':', $key);
            $id = (int) $id;
            $inv = Inventory::where('workshop_id', $ws)->where('item_type', $type)->where('item_id', $id)->get();
            $last = VendorPrice::where('workshop_id', $ws)->where('item_type', $type)->where('item_id', $id)->orderByDesc('recorded_at')->first();
            $vendor = $last ? Vendor::find($last->vendor_id) : null;
            $lead = $vendor?->lead_time_days;
            $res = $type === 'material' ? $reserved->where('material_id', $id) : collect();
            $receipts = $open->where('item_type', $type)->where('item_id', $id)->map(fn ($r) => ['ref' => $r->po_code, 'qty' => (float) $r->quantity - (float) $r->received_quantity,
                'date' => $r->expected_on ? max(substr((string) $r->expected_on, 0, 10), $today) : ($lead !== null ? today()->addDays($lead)->toDateString() : $today)])->filter(fn ($r) => $r['qty'] > 0)->values()->all();
            $rows = array_map(fn ($d) => $d + ['reserved' => (float) ($res->firstWhere('reserved_project_id', $d['project_id'])?->n ?? 0)], $list);
            $name = $type === 'material' ? Material::whereKey($id)->value('name') : HardwareItem::whereKey($id)->value('name');
            $r = Mrp::item($rows, (float) $inv->sum('quantity'), (float) $res->sum('n'), $receipts, $lead, $today, true);
            $byRef = collect($list)->keyBy('ref');
            $r['demands'] = array_map(fn ($d) => $d + array_intersect_key($byRef[$d['ref']] ?? [], array_flip(['order', 'project_id', 'project', 'firm'])), $r['demands']);
            $r['delayed'] = array_values(array_filter($r['demands'], fn ($x) => $x['delay_days'] === null || $x['delay_days'] > 0));
            $items[] = ['item_type' => $type, 'item_id' => $id, 'name' => $name ?? "#{$id}", 'unit' => $inv->first()->unit ?? ($type === 'material' ? 'chapa' : 'un'), 'tracked' => $inv->isNotEmpty(),
                'vendor_id' => $vendor?->id, 'vendor' => $vendor?->name, 'last_cost_cents' => $last ? (int) $last->unit_cost_cents : null,
                'pending_approval' => (float) ($pendingApproval[$key] ?? 0), 'receipts' => $receipts,
                'offcuts' => $type === 'material' ? Offcut::where('workshop_id', $ws)->where('material_id', $id)->where('status', 'available')->count() : null] + $r;
        }
        usort($items, fn ($a, $b) => [$b['net'] > 0, $b['late_order'], $a['order_by'] ?? '9999', $a['name']] <=> [$a['net'] > 0, $a['late_order'], $b['order_by'] ?? '9999', $b['name']]);
        $short = array_filter($items, fn ($i) => $i['net'] > 0);

        return ['today' => $today, 'items' => $items, 'warnings' => $warnings,
            'alerts' => ['short_items' => count($short), 'buy_now' => count(array_filter($short, fn ($i) => $i['late_order'])),
                'delayed_orders' => array_values(array_unique(array_merge(...array_map(fn ($i) => array_column($i['delayed'], 'ref'), $items ?: [['delayed' => []]])))),
                'without_lead_time' => count(array_filter($short, fn ($i) => $i['lead_days'] === null))]];
    }

    /** Gera rascunhos de pedido de compra (agrupados por fornecedor) com as faltas escolhidas — mesmo caminho da sugestão de compra. */
    public function purchase(WorkshopMember $m, array $rows): array
    {
        return app(PurchasingService::class)->ordersFromSuggestions($m, $rows, 'mrp');
    }
}
