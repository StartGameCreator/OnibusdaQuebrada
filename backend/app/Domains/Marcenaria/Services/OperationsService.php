<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\CashFlow;
use App\Domains\Marcenaria\Erp\ErpSetup;
use App\Domains\Marcenaria\Erp\ProposalService;
use App\Domains\Marcenaria\Erp\StockService;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\InventoryMovement;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Fase 5 (ADR-067): quadro de produção, estoque, financeiro (contas e fluxo de caixa), garantias e indicadores.
 * Tudo filtrado pela marcenaria resolvida no WorkshopAccess.
 */
class OperationsService
{
    public function __construct(private readonly AuditLogger $audit) {}

    // ------------------------------------------------------------------ produção (Kanban)

    public function board(int $workshopId): array
    {
        $list = ProductionOrder::where('workshop_id', $workshopId)->where(fn ($q) => $q->where('stage', '!=', 'delivered')->orWhere('updated_at', '>', now()->subDays(30)))
            ->orderBy('stage')->orderBy('position')->orderBy('id')->limit(500)->get();
        $orders = Order::whereIn('id', $list->pluck('order_id')->filter())->with('customer:id,name', 'project:id,title,code')->get()->keyBy('id');
        $users = WorkshopMember::where('workshop_id', $workshopId)->where('status', 'active')->with('user:id,name')->get()->mapWithKeys(fn ($m) => [$m->user_id => $m->user?->name]);

        return ['stages' => McCatalog::PRODUCTION_STAGES, 'cards' => $list->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'stage' => $p->stage, 'position' => $p->position,
            'due_on' => $p->due_on?->toDateString(), 'late' => $p->due_on && $p->stage !== 'delivered' && $p->due_on->lt(today()), 'notes' => $p->notes,
            'assigned' => $p->assigned_user_id ? ['id' => $p->assigned_user_id, 'name' => $users[$p->assigned_user_id] ?? null] : null,
            'order' => ($o = $orders[$p->order_id] ?? null) ? ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'customer' => $o->customer?->name] : null,
            'project' => ($o && $o->project) ? ['id' => $o->project->id, 'title' => $o->project->title, 'code' => $o->project->code] : null])->values(),
            'members' => $users];
    }

    public function moveCard(int $workshopId, int $id, array $d, int $userId): ProductionOrder
    {
        $p = ProductionOrder::where('workshop_id', $workshopId)->findOrFail($id);
        if (array_key_exists('assigned_user_id', $d) && $d['assigned_user_id'] && ! WorkshopMember::where('workshop_id', $workshopId)->where('user_id', $d['assigned_user_id'])->where('status', 'active')->exists()) {
            throw new TrackingException('not_member', 'Essa pessoa não é da equipe.', 422);
        }
        $upd = array_intersect_key($d, array_flip(['stage', 'position', 'assigned_user_id', 'due_on', 'notes']));
        if (($upd['stage'] ?? null) === 'delivered' && ! $p->finished_at) {
            $upd['finished_at'] = now();
        }
        $before = $p->stage;
        $p->update($upd);
        // corte terminado (ADR-076): chapas físicas em corte do projeto passam a consumidas/transformadas em sobras
        $after = ['edging', 'drilling', 'assembly_prep', 'finishing', 'ready', 'delivered'];
        if ($p->project_id && in_array($before, ['backlog', 'cutting'], true) && in_array($p->stage, $after, true)) {
            app(StockService::class)->finishCutting((int) $p->workshop_id, (int) $p->project_id, $userId);
        }
        $this->audit->log('marcenaria.production_moved', $p, $upd, $userId);

        return $p;
    }

    /** Mantém a ordem de produção no mesmo passo do pedido. */
    public function syncStage(Order $o, string $status): void
    {
        $stage = ['finishing' => 'finishing', 'ready' => 'ready', 'in_transit' => 'ready', 'assembling' => 'ready', 'completed' => 'delivered'][$status] ?? null;
        if ($stage) {
            ProductionOrder::where('order_id', $o->id)->update(['stage' => $stage] + ($stage === 'delivered' ? ['finished_at' => now()] : []));
        }
    }

    // ------------------------------------------------------------------ estoque

    private function itemName(string $type, int $id, int $workshopId): ?string
    {
        if ($type === 'product') { // produto do PDV (ADR-074): só da própria marcenaria
            return Product::where('workshop_id', $workshopId)->whereKey($id)->value('name');
        }
        $q = ($type === 'material' ? Material::query() : HardwareItem::query())->where('id', $id)->where(fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId));

        return $q->value('name');
    }

    public function stock(int $workshopId): array
    {
        $items = Inventory::where('workshop_id', $workshopId)->orderBy('item_type')->orderBy('id')->get();
        $names = ['product' => Product::whereIn('id', $items->where('item_type', 'product')->pluck('item_id'))->pluck('name', 'id'),
            'material' => Material::whereIn('id', $items->where('item_type', 'material')->pluck('item_id'))->pluck('name', 'id'),
            'hardware' => HardwareItem::whereIn('id', $items->where('item_type', 'hardware')->pluck('item_id'))->pluck('name', 'id')];

        return $items->map(fn ($i) => ['id' => $i->id, 'item_type' => $i->item_type, 'item_id' => $i->item_id, 'name' => $names[$i->item_type][$i->item_id] ?? '—',
            'quantity' => $i->quantity, 'unit' => $i->unit, 'min_quantity' => $i->min_quantity, 'location' => $i->location,
            'low' => $i->min_quantity !== null && $i->quantity <= $i->min_quantity,
            'movements' => InventoryMovement::where('inventory_id', $i->id)->orderByDesc('id')->limit(5)->get(['kind', 'quantity', 'note', 'ref_type', 'ref_id', 'created_at'])])->values()->all();
    }

    /** Entrada, saída ou ajuste (ajuste define o saldo). Saída maior que o saldo deixa negativo e avisa: o estoque real manda. */
    public function move(int $workshopId, string $type, int $itemId, string $kind, float $qty, ?string $note, ?int $userId, ?string $refType = null, ?int $refId = null): Inventory
    {
        $name = $this->itemName($type, $itemId, $workshopId) ?? throw new TrackingException('item_invalid', 'Item não encontrado no seu catálogo.', 422);
        if ($qty < 0 || ($kind !== 'adjust' && $qty == 0)) {
            throw new TrackingException('qty_invalid', 'Quantidade inválida.', 422);
        }

        return DB::transaction(function () use ($workshopId, $type, $itemId, $kind, $qty, $note, $userId, $refType, $refId) {
            $unit = match ($type) {
                'material' => Material::find($itemId)?->sale_unit === 'm' ? 'm' : 'chapa',
                'product' => mb_substr((string) Product::whereKey($itemId)->value('unit'), 0, 6) ?: 'un',
                default => 'un',
            };
            $inv = Inventory::where('workshop_id', $workshopId)->where('item_type', $type)->where('item_id', $itemId)->lockForUpdate()->first()
                ?? Inventory::create(['workshop_id' => $workshopId, 'warehouse_id' => ErpSetup::defaultWarehouseId($workshopId),
                    'item_type' => $type, 'item_id' => $itemId, 'quantity' => 0, 'unit' => $unit]);
            $new = match ($kind) {
                'in' => $inv->quantity + $qty, 'out' => $inv->quantity - $qty, default => $qty
            };
            InventoryMovement::create(['inventory_id' => $inv->id, 'kind' => $kind, 'quantity' => $kind === 'adjust' ? $new - $inv->quantity : ($kind === 'out' ? -$qty : $qty),
                'ref_type' => $refType, 'ref_id' => $refId, 'user_id' => $userId, 'note' => $note ? mb_substr($note, 0, 200) : null]);
            $inv->update(['quantity' => round($new, 3)]);

            return $inv;
        });
    }

    /** Plano finalizado: baixa as chapas novas de cada material, só se o material é controlado no estoque. */
    public function consumePlan(CuttingPlan $plan, int $userId): void
    {
        $byMaterial = [];
        foreach ($plan->sheets()->get() as $s) {
            if (! $s->offcut_id) {
                $byMaterial[$s->material_id] = ($byMaterial[$s->material_id] ?? 0) + 1;
            }
        }
        foreach ($byMaterial as $mid => $n) {
            if (Inventory::where('workshop_id', $plan->workshop_id)->where('item_type', 'material')->where('item_id', $mid)->exists()) {
                $this->move((int) $plan->workshop_id, 'material', $mid, 'out', $n, "Plano de corte #{$plan->id}", $userId, 'cutting_plan', $plan->id);
            }
        }
    }

    /** Pedido em produção: baixa as ferragens do projeto que a marcenaria controla no estoque (pelo item ligado ao motor). */
    public function consumeHardware(Order $o, int $userId): void
    {
        $hw = $o->project?->currentVersion?->snapshot['result']['hardware'] ?? [];
        $items = HardwareItem::where('workshop_id', $o->workshop_id)->whereNotNull('engine_key')->get()->keyBy('engine_key');
        foreach ($hw as $h) {
            $item = $items[$h['key']] ?? null;
            if ($item && Inventory::where('workshop_id', $o->workshop_id)->where('item_type', 'hardware')->where('item_id', $item->id)->exists()) {
                $this->move((int) $o->workshop_id, 'hardware', $item->id, 'out', $h['quantity'], "Pedido {$o->code}", $userId, 'order', $o->id);
            }
        }
    }

    // ------------------------------------------------------------------ financeiro

    /** Venda paga: entrada bruta + saídas já descontadas pelo Mercado Pago (tarifa e comissão), para o caixa bater com o líquido. */
    public function recordSale(Order $o, Payment $p): void
    {
        if (FinancialTransaction::where('payment_id', $p->id)->exists()) {
            return; // idempotente
        }
        $day = ($p->approved_at ?? now())->toDateString();
        $base = ['workshop_id' => $o->workshop_id, 'order_id' => $o->id, 'payment_id' => $p->id, 'counterparty' => $o->customer?->name];
        app(ProposalService::class)->settledByPayment($o); // pago integral: cronograma por etapa deixa de cobrar (ADR-079)
        FinancialTransaction::create($base + ['kind' => 'receivable', 'category' => 'venda', 'description' => "Pedido {$o->code}", 'amount_cents' => $p->amount_cents,
            'due_on' => $day, 'paid_on' => $day, 'status' => 'paid']);
        if ($p->provider === 'mercadopago') {
            if ($p->fee_cents > 0) {
                FinancialTransaction::create($base + ['kind' => 'payable', 'category' => 'tarifas', 'description' => "Tarifa Mercado Pago — {$o->code}", 'amount_cents' => $p->fee_cents,
                    'due_on' => $day, 'paid_on' => $day, 'status' => 'paid', 'counterparty' => 'Mercado Pago']);
            }
            if ($p->marketplace_fee_cents > 0) {
                FinancialTransaction::create($base + ['kind' => 'payable', 'category' => 'comissao_plataforma', 'description' => "Comissão (split) — {$o->code}", 'amount_cents' => $p->marketplace_fee_cents,
                    'due_on' => $day, 'paid_on' => $day, 'status' => 'paid', 'counterparty' => 'Marceneiros da Quebrada']);
            }
        } elseif ($p->marketplace_fee_cents > 0) {
            FinancialTransaction::create($base + ['kind' => 'payable', 'category' => 'comissao_plataforma', 'description' => "Comissão a faturar — {$o->code}", 'amount_cents' => $p->marketplace_fee_cents,
                'due_on' => now()->addDays(30)->toDateString(), 'status' => 'open', 'counterparty' => 'Marceneiros da Quebrada']);
        }
    }

    public function recordRefund(Order $o, Payment $p): void
    {
        FinancialTransaction::create(['workshop_id' => $o->workshop_id, 'order_id' => $o->id, 'payment_id' => $p->id, 'kind' => 'payable', 'category' => 'estorno',
            'description' => "Estorno do pedido {$o->code}", 'amount_cents' => $p->amount_cents, 'due_on' => today(), 'paid_on' => today(), 'status' => 'paid', 'counterparty' => $o->customer?->name]);
        FinancialTransaction::where('payment_id', $p->id)->where('category', 'comissao_plataforma')->where('status', 'open')->update(['status' => 'cancelled']);
    }

    public function cashflow(int $workshopId, int $months = 6): array
    {
        $from = now()->startOfMonth()->subMonths(2);
        $tx = FinancialTransaction::where('workshop_id', $workshopId)->where(fn ($q) => $q->where('due_on', '>=', $from)->orWhere('paid_on', '>=', $from))->get()
            ->map(fn ($t) => ['kind' => $t->kind, 'amount_cents' => (int) $t->amount_cents, 'due_on' => $t->due_on->toDateString(), 'paid_on' => $t->paid_on?->toDateString(), 'status' => $t->status])->all();

        return (new CashFlow)->summary($tx, today()->toDateString(), $from->format('Y-m'), $months + 2);
    }

    /** Rentabilidade por pedido (preço − custo de material/serviço do orçamento − comissão − tarifa) e desperdício dos planos finais. */
    public function reports(int $workshopId): array
    {
        $orders = Order::where('workshop_id', $workshopId)->whereIn('status', ['paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed'])
            ->with('quote', 'project:id,title')->orderByDesc('id')->limit(100)->get();
        $rows = $orders->map(function ($o) {
            $t = $o->quote?->price_snapshot['totals'] ?? [];
            $fee = (int) Payment::where('order_id', $o->id)->where('status', 'approved')->sum('fee_cents');
            $cost = (int) ($t['cost_cents'] ?? 0);
            $profit = (int) $o->total_cents - $cost - (int) $o->commission_cents - $fee - (int) ($t['tax_cents'] ?? 0);

            return ['order' => $o->code, 'project' => $o->project?->title, 'status' => $o->status, 'revenue_cents' => (int) $o->total_cents, 'cost_cents' => $cost, 'tax_cents' => (int) ($t['tax_cents'] ?? 0),
                'commission_cents' => (int) $o->commission_cents, 'fee_cents' => $fee, 'profit_cents' => $profit, 'margin_pct' => $o->total_cents ? round($profit / $o->total_cents * 100, 1) : null];
        });
        $plans = CuttingPlan::where('workshop_id', $workshopId)->where('status', 'final')->where('finalized_at', '>', now()->subDays(90))->get();

        return ['orders' => $rows, 'totals' => ['revenue_cents' => $rows->sum('revenue_cents'), 'profit_cents' => $rows->sum('profit_cents')],
            'waste' => ['plans' => $plans->count(), 'sheets' => (int) $plans->sum('sheets_count'), 'avg_utilization' => $plans->count() ? round($plans->avg('utilization'), 1) : null,
                'waste_m2' => round($plans->sum('waste_area_mm2') / 1_000_000, 2)],
            'note' => 'Custo = materiais e serviços lançados no orçamento (retrato da emissão). Despesas fixas aparecem no fluxo de caixa.'];
    }

    // ------------------------------------------------------------------ garantias

    public function warranties(int $workshopId): array
    {
        Warranty::where('workshop_id', $workshopId)->where('status', 'active')->where('ends_on', '<', today())->update(['status' => 'expired']);

        return Warranty::where('workshop_id', $workshopId)->orderByDesc('id')->limit(300)->get()->map(function ($w) {
            $o = Order::with('customer:id,name', 'project:id,title')->find($w->order_id);

            return ['id' => $w->id, 'starts_on' => $w->starts_on->toDateString(), 'ends_on' => $w->ends_on->toDateString(), 'status' => $w->status, 'terms' => $w->terms,
                'order' => $o ? ['id' => $o->id, 'code' => $o->code, 'customer' => $o->customer?->name, 'project' => $o->project?->title] : null];
        })->all();
    }
}
