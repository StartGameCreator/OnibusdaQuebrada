<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\ProjectCost;
use App\Domains\Marcenaria\Engine\Workforce;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\Employee;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\TimeEntry;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\ProductionService;
use App\Domains\Marcenaria\Support\McCatalog;

/**
 * Custeio por projeto (ADR-078, seção 26). Previsto: lista de materiais do motor de engenharia (`ProductionService::bom`)
 * e tempos estimados das etapas × custo/hora. Realizado: chapas físicas (parte do custo que ficou no projeto, ADR-076),
 * sobras usadas, etapas apontadas (estação = trabalho, máquina = hora de máquina, energia pela potência), retrabalho,
 * contas a pagar ligadas ao projeto pelo plano de contas, tarifas e comissões do pedido e despesas indiretas (% da marcenaria).
 * Sem dado → categoria marcada como incompleta, nunca zero inventado.
 */
class CostingService
{
    /** Contas do plano → categoria do custeio. */
    private const BY_CODE = ['3.05' => 'outsourced', '3.06' => 'transport', '3.07' => 'consumables', '3.08' => 'assembly', '2.01' => 'taxes', '4.03' => 'fees', '4.04' => 'commissions', '4.05' => 'commissions'];

    public function __construct(private readonly AuditLogger $audit, private readonly ProductionService $production) {}

    public function settings(int $ws): array
    {
        $s = Workshop::whereKey($ws)->value('pos_settings');
        $s = is_string($s) ? json_decode($s, true) : ($s ?? []);

        return ['energy_kwh_cents' => $s['energy_kwh_cents'] ?? null, 'overhead_bp' => $s['overhead_bp'] ?? null];
    }

    public function saveSettings(WorkshopMember $m, array $d): array
    {
        $w = Workshop::findOrFail($m->workshop_id);
        $w->update(['pos_settings' => array_merge($w->pos_settings ?? [], ['energy_kwh_cents' => $d['energy_kwh_cents'] ?? null, 'overhead_bp' => $d['overhead_bp'] ?? null])]);
        $this->audit->log('marcenaria.costing_settings', $w, $d, $m->user_id);

        return $this->settings($m->workshop_id);
    }

    public function project(int $ws, int $projectId): array
    {
        $p = Project::where('workshop_id', $ws)->findOrFail($projectId);
        $cfg = $this->settings($ws);
        $order = Order::where('project_id', $p->id)->whereNotIn('status', ['cancelled', 'refunded'])->orderByDesc('id')->first();
        $bom = $p->current_version_id ? $this->production->bom($p) : ['lines' => []];
        $sumType = function (string $type) use ($bom) {
            $l = array_filter($bom['lines'], fn ($x) => $x['type'] === $type);
            if (! $l) {
                return 0;
            }

            return in_array(null, array_column($l, 'total_cents'), true) ? null : (int) array_sum(array_column($l, 'total_cents'));
        };
        $planned = ['sheets' => $sumType('sheet'), 'edge' => $sumType('edge'), 'hardware' => $sumType('hardware')];
        $actual = ['edge' => $planned['edge'], 'hardware' => $planned['hardware']]; // fita e ferragens saem pela lista do projeto
        $notes = [];

        // chapas físicas do projeto (parte do custo que ficou com ele depois de ratear as sobras)
        $sheets = Sheet::where('workshop_id', $ws)->where('reserved_project_id', $p->id)->whereIn('status', ['cutting', 'partial', 'offcuts', 'consumed'])->get();
        if ($sheets->isNotEmpty()) {
            $actual['sheets'] = $sheets->contains(fn ($s) => $s->cost_cents === null) ? null : (int) $sheets->sum(fn ($s) => $s->consumed_cost_cents ?? $s->cost_cents);
        } else {
            $actual['sheets'] = $planned['sheets'];
            $notes[] = 'Chapas pelo preço do catálogo: nenhuma chapa física foi ligada a este projeto.';
        }
        $plan = $p->current_version_id ? CuttingPlan::where('project_version_id', $p->current_version_id)->where('status', 'final')->orderByDesc('id')->first() : null;
        $offs = $plan ? Offcut::where('used_plan_id', $plan->id)->get() : collect();
        if ($offs->isNotEmpty()) {
            $actual['offcuts'] = (int) $offs->sum('cost_cents');
        }

        // etapas: previsto (estimado) e realizado (apontado)
        $pos = ProductionOrder::where('project_id', $p->id)->pluck('id');
        $ops = ProductionOperation::whereIn('production_order_id', $pos)->get();
        $centers = WorkCenter::whereIn('id', $ops->pluck('work_center_id')->filter())->get()->keyBy('id');
        $acc = ['labor' => [0, 0, false, false], 'machine' => [0, 0, false, false], 'energy' => [0, 0, false, false]]; // [previsto, realizado, falta previsto, falta realizado]
        $kwh = $cfg['energy_kwh_cents'] !== null ? (int) $cfg['energy_kwh_cents'] : null;
        $add = function (int $i, string $key, int $min, ?WorkCenter $c) use (&$acc, $kwh) {
            $r = ProjectCost::machine($min, $c?->hourly_cost_cents !== null ? (int) $c->hourly_cost_cents : null, $c?->power_kw !== null ? (float) $c->power_kw : null, $kwh);
            if ($r['machine'] === null) {
                $acc[$key][$i + 2] = true;
            } else {
                $acc[$key][$i] += $r['machine'];
            }
            if ($key === 'machine') {
                if ($r['energy'] === null) {
                    $acc['energy'][$i + 2] = true;
                } else {
                    $acc['energy'][$i] += $r['energy'];
                }
            }
        };
        foreach ($ops->where('is_rework', false) as $op) { // retrabalho já entra pelo custo da não conformidade
            $c = $op->work_center_id ? ($centers[$op->work_center_id] ?? null) : null;
            $key = $c && $c->kind === 'machine' ? 'machine' : 'labor';
            if ($op->status !== 'skipped') {
                if ($op->estimated_minutes === null) {
                    $acc[$key][2] = true;
                } elseif ($op->estimated_minutes > 0) {
                    $add(0, $key, (int) $op->estimated_minutes, $c);
                }
            }
            if ($op->actual_minutes > 0) {
                $add(1, $key, (int) $op->actual_minutes, $c);
            }
        }
        if (! $ops->contains(fn ($o) => ($centers[$o->work_center_id] ?? null)?->kind === 'machine')) {
            unset($acc['energy']);
        }
        if ($ops->isNotEmpty()) {
            foreach ($acc as $k => [$pl, $ac, $missP, $missA]) {
                $planned[$k] = $missP ? null : $pl;
                $actual[$k] = $missA ? null : $ac;
            }
            if (isset($acc['energy']) && $acc['energy'][3] && $cfg['energy_kwh_cents'] === null) {
                $notes[] = 'Energia: informe o preço do kWh nas configurações do custeio.';
            }
        } else {
            $notes[] = 'Sem etapas de produção: horas de trabalho e de máquina não entram.';
        }
        $nc = Nonconformity::whereIn('production_order_id', $pos)->get();
        if ($nc->isNotEmpty()) {
            $actual['rework'] = $nc->contains(fn ($n) => ! $n->cost_complete) ? null : (int) $nc->sum('total_cost_cents');
        }

        // horas apontadas por colaborador (ADR-081) fora da fábrica — produção já vem do PCP
        $te = TimeEntry::where('project_id', $p->id)->where('status', 'approved')->where('stage', '!=', 'production')->get();
        if ($te->isNotEmpty()) {
            $rates = Employee::whereIn('id', $te->pluck('employee_id'))->pluck('hourly_cost_cents', 'id');
            foreach ($te->groupBy(fn ($t) => in_array($t->stage, ['assembly', 'delivery'], true) ? 'assembly' : 'labor') as $key => $g) {
                $sum = 0;
                $miss = false;
                foreach ($g as $t) {
                    $c = Workforce::laborCost((int) $t->minutes, isset($rates[$t->employee_id]) ? (int) $rates[$t->employee_id] : null);
                    if ($c === null) {
                        $miss = true;
                    } else {
                        $sum += $c;
                    }
                }
                if ($miss) {
                    $notes[] = 'Há horas apontadas por colaborador sem custo/hora: informe em Pessoas.';
                }
                $actual[$key] = $miss || (array_key_exists($key, $actual) && $actual[$key] === null) ? null : ($actual[$key] ?? 0) + $sum;
            }
        }

        // contas a pagar ligadas ao projeto ou às tarifas/comissões do pedido
        $codes = ChartAccount::where('workshop_id', $ws)->pluck('code', 'id');
        $legacy = ChartAccount::where('workshop_id', $ws)->whereNotNull('legacy_category')->pluck('code', 'legacy_category');
        $txs = FinancialTransaction::where('workshop_id', $ws)->where('kind', 'payable')->whereNotIn('status', ['cancelled', 'reversed', 'renegotiated'])
            ->where(fn ($q) => $q->where('project_id', $p->id)->when($order, fn ($w) => $w->orWhere('order_id', $order->id)))->get();
        foreach ($txs as $t) {
            $code = $t->chart_account_id ? ($codes[$t->chart_account_id] ?? null) : ($legacy[$t->category] ?? null);
            $cat = self::BY_CODE[$code] ?? ($t->project_id ? 'outsourced' : null);
            if ($cat && ! (array_key_exists($cat, $actual) && $actual[$cat] === null)) { // incompleto continua incompleto
                $actual[$cat] = ($actual[$cat] ?? 0) + (int) $t->amount_cents;
            }
        }
        if ($cfg['overhead_bp'] !== null) {
            $direct = fn (array $a) => array_sum(array_map(fn ($v) => $v ?? 0, $a));
            $planned['overhead'] = intdiv($direct($planned) * (int) $cfg['overhead_bp'] + 5000, 10000);
            $actual['overhead'] = intdiv($direct($actual) * (int) $cfg['overhead_bp'] + 5000, 10000);
        } else {
            $notes[] = 'Despesas indiretas: defina o percentual nas configurações do custeio.';
        }

        return ['project' => ['id' => $p->id, 'title' => $p->title, 'code' => $p->code, 'category' => $p->category, 'category_label' => McCatalog::FURNITURE[$p->category] ?? null],
            'order' => $order ? ['id' => $order->id, 'code' => $order->code, 'status' => $order->status] : null, 'notes' => $notes, 'missing_prices' => $bom['missing_prices'] ?? []]
            + ProjectCost::compare($order ? (int) $order->total_cents : null, $planned, $actual);
    }

    /** Rentabilidade por tipo de móvel, por modalidade e por material principal (pedidos pagos no período). */
    public function profitability(int $ws, string $from, string $to): array
    {
        $orders = Order::where('workshop_id', $ws)->whereNotNull('project_id')->whereNotNull('paid_at')->whereNotIn('status', ['cancelled', 'refunded'])
            ->whereBetween('paid_at', [$from, $to.' 23:59:59'])->orderByDesc('paid_at')->limit(200)->get();
        $rows = [];
        foreach ($orders as $o) {
            $c = $this->project($ws, (int) $o->project_id);
            $p = Project::find($o->project_id);
            $mainSheet = Sheet::where('reserved_project_id', $o->project_id)->selectRaw('material_id, count(*) as n')->groupBy('material_id')->orderByDesc('n')->first();
            $rows[] = ['order' => $o->code, 'project' => $c['project']['title'], 'category' => $c['project']['category_label'] ?? 'Sem categoria',
                'mode' => McCatalog::COMMERCIAL_MODES[$p?->commercial_mode] ?? 'Não informado', 'material' => $mainSheet ? Material::whereKey($mainSheet->material_id)->value('name') : 'Sem chapa ligada',
                'price' => $c['price'] ?? 0, 'cost' => $c['actual_total'], 'profit' => $c['actual']['profit'] ?? 0, 'margin_pct' => $c['actual']['margin_pct'], 'incomplete' => (bool) $c['actual_incomplete']];
        }
        $group = fn (string $k) => collect($rows)->groupBy($k)->map(fn ($g, $name) => ['name' => $name, 'orders' => $g->count(), 'price' => $g->sum('price'), 'cost' => $g->sum('cost'),
            'profit' => $g->sum('profit'), 'margin_pct' => $g->sum('price') > 0 ? round($g->sum('profit') * 100 / $g->sum('price'), 1) : null, 'incomplete' => $g->where('incomplete', true)->count()])
            ->sortByDesc('margin_pct')->values()->all();

        return ['orders' => $rows, 'by_category' => $group('category'), 'by_mode' => $group('mode'), 'by_material' => $group('material')];
    }
}
