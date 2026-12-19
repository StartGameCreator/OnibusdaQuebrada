<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\CashFlow;
use App\Domains\Marcenaria\Engine\Kpi;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\Payment;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\Visit;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Builder;

/**
 * Painel executivo do ERP (ADR-073, seção 6 do prompt): tudo calculado das tabelas reais da marcenaria.
 * Indicador que depende de módulo ainda não construído volta com `available: false` — nunca com número inventado.
 * Custos e margens só para quem tem `costs.view`; financeiro só para `finance.view`.
 */
class DashboardService
{
    private const SOLD = ['paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed'];

    /** @param array{from:string,to:string,channel?:?string,branch_id?:?int,seller_user_id?:?int} $f */
    public function build(int $workshopId, array $f, bool $costs, bool $finance): array
    {
        [$pf, $pt] = Kpi::previousPeriod($f['from'], $f['to']);
        $cur = $this->sales($workshopId, $f['from'], $f['to'], $f);
        $prev = $this->sales($workshopId, $pf, $pt, $f);
        $today = now()->toDateString();
        $monthStart = now()->startOfMonth()->toDateString();

        $quotesSent = Quote::where('workshop_id', $workshopId)->whereBetween('sent_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->count();
        $quotesApproved = Quote::where('workshop_id', $workshopId)->whereBetween('accepted_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->count();
        $quotesPending = Quote::where('workshop_id', $workshopId)->where('status', 'sent')->where(fn ($q) => $q->whereNull('valid_until')->orWhere('valid_until', '>=', $today))->count();

        $out = [
            'period' => ['from' => $f['from'], 'to' => $f['to'], 'previous' => ['from' => $pf, 'to' => $pt]],
            'sales' => [
                'revenue_cents' => $cur['revenue'], 'revenue_change' => Kpi::change($cur['revenue'], $prev['revenue']),
                'count' => $cur['count'], 'count_change' => Kpi::change($cur['count'], $prev['count']),
                'ticket_cents' => Kpi::ticket($cur['revenue'], $cur['count']), 'ticket_change' => Kpi::change((int) Kpi::ticket($cur['revenue'], $cur['count']), (int) Kpi::ticket($prev['revenue'], $prev['count'])),
                'today_cents' => $this->sales($workshopId, $today, $today, $f)['revenue'],
                'month_cents' => $this->sales($workshopId, $monthStart, $today, $f)['revenue'],
                'by_channel' => $cur['by_channel'],
                'series' => Kpi::dailySeries($cur['by_day'], $f['from'], $f['to']),
                'previous_series' => Kpi::dailySeries($prev['by_day'], $pf, $pt),
            ],
            'quotes' => ['pending' => $quotesPending, 'sent' => $quotesSent, 'approved' => $quotesApproved, 'conversion' => Kpi::conversion($quotesApproved, $quotesSent)],
            'production' => $this->production($workshopId, $f),
            'stock' => $this->stock($workshopId, $f),
            'agenda' => $this->agenda($workshopId),
            'not_available_yet' => ['Comissões de vendedores' => 'Fase 5 (funcionários e comissões)', 'Saldo por conta bancária' => 'Fase 5 (financeiro)'],
        ];
        if ($costs) {
            $out['profit'] = $this->profit($workshopId, $f);
        }
        if ($finance) {
            $out['finance'] = $this->finance($workshopId);
        }

        return $out;
    }

    private function orders(int $w, string $from, string $to, array $f): Builder
    {
        return Order::where('workshop_id', $w)->whereIn('status', self::SOLD)->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($f['channel'] ?? null, fn ($q, $c) => $q->where('channel', $c))
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['seller_user_id'] ?? null, fn ($q, $s) => $q->where('seller_user_id', $s));
    }

    private function sales(int $w, string $from, string $to, array $f): array
    {
        $rows = $this->orders($w, $from, $to, $f)->get(['total_cents', 'paid_at', 'channel']);
        $byDay = [];
        $byChannel = [];
        foreach ($rows as $o) {
            $d = $o->paid_at->toDateString();
            $byDay[$d] = ($byDay[$d] ?? 0) + (int) $o->total_cents;
            $c = $o->channel ?: 'marketplace';
            $byChannel[$c] ??= ['channel' => $c, 'label' => McCatalog::SALES_CHANNELS[$c] ?? $c, 'count' => 0, 'cents' => 0];
            $byChannel[$c]['count']++;
            $byChannel[$c]['cents'] += (int) $o->total_cents;
        }

        // vendas de balcão (PDV, ADR-074) entram como canal "pos"
        $pos = $this->posSales($w, $from, $to, $f)->get(['total_cents', 'completed_at']);
        foreach ($pos as $s) {
            $d = $s->completed_at->toDateString();
            $byDay[$d] = ($byDay[$d] ?? 0) + (int) $s->total_cents;
        }
        if ($pos->isNotEmpty()) {
            $byChannel['pos'] = ['channel' => 'pos', 'label' => McCatalog::SALES_CHANNELS['pos'], 'count' => $pos->count(), 'cents' => (int) $pos->sum('total_cents')];
        }

        return ['revenue' => (int) $rows->sum('total_cents') + (int) $pos->sum('total_cents'), 'count' => $rows->count() + $pos->count(), 'by_day' => $byDay, 'by_channel' => array_values($byChannel)];
    }

    private function posSales(int $w, string $from, string $to, array $f): Builder
    {
        return PosSale::where('workshop_id', $w)->where('status', 'completed')->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when(($f['channel'] ?? null) && $f['channel'] !== 'pos', fn ($q) => $q->whereRaw('1 = 0'))
            ->when($f['branch_id'] ?? null, fn ($q, $b) => $q->where('branch_id', $b))
            ->when($f['seller_user_id'] ?? null, fn ($q, $s) => $q->where('seller_user_id', $s));
    }

    /** Lucro bruto e margem de contribuição dos pedidos pagos no período (custo do orçamento aprovado). */
    private function profit(int $w, array $f): array
    {
        $orders = $this->orders($w, $f['from'], $f['to'], $f)->with('quote')->get();
        $revenue = (int) $orders->sum('total_cents');
        $cost = 0;
        $tax = 0;
        $withCost = 0;
        foreach ($orders as $o) {
            $t = $o->quote?->price_snapshot['totals'] ?? null;
            if ($t && isset($t['cost_cents'])) {
                $withCost++;
                $cost += (int) $t['cost_cents'];
                $tax += (int) ($t['tax_cents'] ?? 0);
            }
        }
        $pos = $this->posSales($w, $f['from'], $f['to'], $f)->get(['total_cents', 'cost_cents']);
        $revenue += (int) $pos->sum('total_cents');
        foreach ($pos as $s) {
            if ($s->cost_cents !== null) {
                $withCost++;
                $cost += (int) $s->cost_cents;
            }
        }
        $fees = (int) Payment::whereIn('order_id', $orders->pluck('id'))->where('status', 'approved')->sum('fee_cents');
        $commission = (int) $orders->sum('commission_cents');
        $gross = $revenue - $cost;

        return ['revenue_cents' => $revenue, 'cost_cents' => $cost, 'gross_cents' => $gross, 'margin_pct' => Kpi::margin($revenue, $cost), 'markup_pct' => Kpi::markup($revenue, $cost),
            'contribution' => Kpi::contribution($revenue, $cost + $tax + $commission + $fees), 'orders_with_cost' => $withCost, 'orders' => $orders->count() + $pos->count(),
            'note' => 'Custo = materiais e serviços do orçamento aprovado; no PDV, custo cadastrado no produto. Venda sem custo conhecido entra sem custo. Custo realizado chega na Fase 5.'];
    }

    private function finance(int $w): array
    {
        $today = now()->toDateString();
        $open = fn (string $kind) => FinancialTransaction::where('workshop_id', $w)->where('kind', $kind)->where('status', 'open');
        $paid = fn (string $kind) => (int) FinancialTransaction::where('workshop_id', $w)->where('kind', $kind)->where('status', 'paid')->sum('amount_cents');
        $from = now()->startOfMonth()->subMonths(2);
        $tx = FinancialTransaction::where('workshop_id', $w)->where(fn ($q) => $q->where('due_on', '>=', $from)->orWhere('paid_on', '>=', $from))->get()
            ->map(fn ($t) => ['kind' => $t->kind, 'amount_cents' => (int) $t->amount_cents, 'due_on' => $t->due_on->toDateString(), 'paid_on' => $t->paid_on?->toDateString(), 'status' => $t->status])->all();

        return [
            'receivable_open_cents' => (int) $open('receivable')->sum('amount_cents'), 'receivable_overdue_cents' => (int) $open('receivable')->where('due_on', '<', $today)->sum('amount_cents'),
            'payable_open_cents' => (int) $open('payable')->sum('amount_cents'), 'payable_overdue_cents' => (int) $open('payable')->where('due_on', '<', $today)->sum('amount_cents'),
            'realized_balance_cents' => $paid('receivable') - $paid('payable'),
            'cashflow' => (new CashFlow)->summary($tx, $today, $from->format('Y-m'), 6),
        ];
    }

    private function production(int $w, array $f): array
    {
        $po = ProductionOrder::where('workshop_id', $w);
        $byStage = (clone $po)->where('stage', '!=', 'delivered')->selectRaw('stage, count(*) as n')->groupBy('stage')->pluck('n', 'stage');
        $late = (clone $po)->where('stage', '!=', 'delivered')->whereNotNull('due_on')->where('due_on', '<', now()->toDateString())->orderBy('due_on')->limit(8)->get(['id', 'code', 'stage', 'due_on', 'project_id']);
        $titles = Project::whereIn('id', $late->pluck('project_id')->filter())->pluck('title', 'id');
        $done = (clone $po)->whereBetween('finished_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->whereNotNull('assigned_user_id')
            ->selectRaw('assigned_user_id, count(*) as n')->groupBy('assigned_user_id')->pluck('n', 'assigned_user_id');
        $names = User::whereIn('id', $done->keys())->pluck('name', 'id');

        return [
            'by_stage' => collect(McCatalog::PRODUCTION_STAGES)->except('delivered')->map(fn ($label, $k) => ['stage' => $k, 'label' => $label, 'count' => (int) ($byStage[$k] ?? 0)])->values(),
            'open' => (int) $byStage->sum(), 'late_count' => (clone $po)->where('stage', '!=', 'delivered')->whereNotNull('due_on')->where('due_on', '<', now()->toDateString())->count(),
            'late' => $late->map(fn ($p) => ['id' => $p->id, 'code' => $p->code, 'stage' => $p->stage, 'due_on' => $p->due_on?->toDateString(), 'project' => $titles[$p->project_id] ?? null])->values(),
            'projects_in_progress' => Project::where('workshop_id', $w)->whereIn('status', ['in_production', 'finishing', 'ready_for_delivery', 'in_transit', 'assembling'])->count(),
            'team' => $done->map(fn ($n, $uid) => ['user_id' => (int) $uid, 'name' => $names[$uid] ?? '—', 'finished' => (int) $n])->sortByDesc('finished')->values(),
        ];
    }

    private function stock(int $w, array $f): array
    {
        $plans = CuttingPlan::where('workshop_id', $w)->where('status', 'final')->whereBetween('finalized_at', [$f['from'].' 00:00:00', $f['to'].' 23:59:59'])->get();
        $low = Inventory::where('workshop_id', $w)->whereNotNull('min_quantity')->whereColumn('quantity', '<=', 'min_quantity')->count();

        return ['critical_items' => $low, 'sheets_consumed' => (int) $plans->sum('sheets_count'),
            'utilization_avg' => $plans->count() ? round((float) $plans->avg('utilization'), 1) : null,
            'waste_m2' => round($plans->sum('waste_area_mm2') / 1_000_000, 2), 'plans' => $plans->count(),
            'offcuts_available' => Offcut::where('workshop_id', $w)->where('status', 'available')->count()];
    }

    private function agenda(int $w): array
    {
        $next = Visit::where('workshop_id', $w)->whereIn('status', ['requested', 'confirmed'])->whereBetween('starts_at', [now(), now()->addDays(7)])->orderBy('starts_at')->get(['id', 'kind', 'starts_at', 'status']);

        return ['assemblies_7d' => $next->where('kind', 'assembly')->count(), 'technical_7d' => $next->where('kind', 'technical')->count(),
            'next' => $next->take(6)->map(fn ($v) => ['id' => $v->id, 'kind' => $v->kind, 'starts_at' => $v->starts_at->toIso8601String(), 'status' => $v->status])->values()];
    }

    /** CSV (Excel abre direto: separador ";" e BOM UTF-8). */
    public static function csv(array $d): string
    {
        $r = fn (?int $c) => $c === null ? '' : number_format($c / 100, 2, ',', '');
        $rows = [['Indicador', 'Valor'], ['Período', $d['period']['from'].' a '.$d['period']['to']], ['Faturamento (R$)', $r($d['sales']['revenue_cents'])],
            ['Vendas', $d['sales']['count']], ['Ticket médio (R$)', $r($d['sales']['ticket_cents'])], ['Orçamentos enviados', $d['quotes']['sent']],
            ['Orçamentos aprovados', $d['quotes']['approved']], ['Conversão (%)', $d['quotes']['conversion'] ?? ''], ['Ordens de produção abertas', $d['production']['open']],
            ['Produção atrasada', $d['production']['late_count']], ['Itens com estoque crítico', $d['stock']['critical_items']], ['Chapas consumidas', $d['stock']['sheets_consumed']],
            ['Aproveitamento médio (%)', $d['stock']['utilization_avg'] ?? ''], ['Sobra de chapa (m²)', $d['stock']['waste_m2']]];
        if (isset($d['profit'])) {
            $rows[] = ['Lucro bruto (R$)', $r($d['profit']['gross_cents'])];
            $rows[] = ['Margem (%)', $d['profit']['margin_pct'] ?? ''];
            $rows[] = ['Margem de contribuição (R$)', $r($d['profit']['contribution']['cents'])];
        }
        $rows[] = [];
        $rows[] = ['Dia', 'Faturamento (R$)'];
        foreach ($d['sales']['series'] as $p) {
            $rows[] = [$p['day'], $r($p['cents'])];
        }
        $esc = fn ($v) => '"'.str_replace('"', '""', (string) $v).'"';

        return "\u{FEFF}".implode("\r\n", array_map(fn ($row) => implode(';', array_map($esc, $row)), $rows))."\r\n";
    }
}
