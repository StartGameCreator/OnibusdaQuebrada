<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\Report;
use App\Domains\Marcenaria\Engine\Workforce;
use App\Domains\Marcenaria\Models\ChartAccount;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\CuttingPlan;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\EmployeeBonus;
use App\Domains\Marcenaria\Models\Employee;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\FiscalDocument;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\InventoryMovement;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Nonconformity;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Order;
use App\Domains\Marcenaria\Models\OrderItem;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\PosSaleItem;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\ProductionOperation;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\StockCount;
use App\Domains\Marcenaria\Models\StockCountItem;
use App\Domains\Marcenaria\Models\Warranty;
use App\Domains\Marcenaria\Models\WorkCenter;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;

/**
 * Relatórios gerenciais (ADR-083, seção 35). Cada relatório lê pelos serviços e tabelas já existentes, com a permissão
 * de quem pede, e devolve colunas tipadas + linhas + totais — o mesmo resultado vira tela, CSV, Excel (`Engine/Xlsx`) e
 * página para imprimir/salvar em PDF. Custos e margens só aparecem para quem tem `costs.view`. Nada aqui grava dados.
 */
class ReportService
{
    private const SOLD = ['paid', 'in_production', 'finishing', 'ready', 'in_transit', 'assembling', 'completed'];

    /** chave => [rótulo, grupo, permissões aceitas, usa período?] */
    public const REPORTS = [
        'sales_period' => ['Vendas por período', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'sales_seller' => ['Vendas por vendedor', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'sales_customer' => ['Vendas por cliente', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'sales_product' => ['Vendas por produto', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'sales_channel' => ['Vendas por canal', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'abc' => ['Curva ABC de vendas', 'Vendas', ['dashboard.view', 'finance.view'], true],
        'commissions' => ['Comissões', 'Vendas', ['finance.view'], true],
        'revenue' => ['Faturamento', 'Financeiro', ['finance.view'], true],
        'profitability' => ['Lucratividade', 'Financeiro', ['costs.view'], true],
        'cash_flow' => ['Fluxo de caixa', 'Financeiro', ['finance.view'], true],
        'payables' => ['Contas a pagar', 'Financeiro', ['finance.view'], true],
        'receivables' => ['Contas a receber', 'Financeiro', ['finance.view'], true],
        'delinquency' => ['Inadimplência', 'Financeiro', ['finance.view'], false],
        'fiscal_documents' => ['Documentos fiscais', 'Financeiro', ['finance.view'], true],
        'stock' => ['Estoque', 'Estoque', ['production.view', 'purchasing.manage'], false],
        'inventory' => ['Inventário (contagens)', 'Estoque', ['production.view', 'stock.adjust'], true],
        'turnover' => ['Giro de estoque', 'Estoque', ['production.view', 'purchasing.manage'], true],
        'material_consumption' => ['Consumo de materiais', 'Estoque', ['production.view'], true],
        'hardware_consumption' => ['Consumo de ferragens', 'Estoque', ['production.view'], true],
        'sheet_utilization' => ['Aproveitamento de chapas', 'Chapas', ['production.view'], true],
        'waste' => ['Desperdício', 'Chapas', ['production.view'], true],
        'offcuts_reused' => ['Sobras reaproveitadas', 'Chapas', ['production.view'], true],
        'production' => ['Produção', 'Produção', ['production.view'], true],
        'productivity' => ['Produtividade', 'Produção', ['people.view'], true],
        'machine_hours' => ['Horas de máquina', 'Produção', ['production.view'], true],
        'rework' => ['Retrabalho', 'Produção', ['production.view', 'quality.manage'], true],
        'deliveries' => ['Entregas', 'Pós-venda', ['logistics.view'], true],
        'assemblies' => ['Montagens', 'Pós-venda', ['logistics.view'], true],
        'warranties' => ['Garantias', 'Pós-venda', ['service.view', 'quotes.manage'], true],
    ];

    public function catalog(WorkshopMember $m): array
    {
        $out = [];
        foreach (self::REPORTS as $k => [$label, $group, $perms, $period]) {
            if ($this->allowed($m, $perms)) {
                $out[] = ['key' => $k, 'label' => $label, 'group' => $group, 'period' => $period];
            }
        }

        return $out;
    }

    private function allowed(WorkshopMember $m, array $perms): bool
    {
        foreach ($perms as $p) {
            if ($m->can($p)) {
                return true;
            }
        }

        return false;
    }

    private static function c(string $key, string $label, string $type = 'text', array $extra = []): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type] + $extra;
    }

    /** @return array{key:string,title:string,from:?string,to:?string,columns:array,rows:array,totals:?array,notes:array} */
    public function build(WorkshopMember $m, string $key, string $from, string $to): array
    {
        $def = self::REPORTS[$key] ?? throw new TrackingException('unknown_report', 'Relatório desconhecido.', 404);
        if (! $this->allowed($m, $def[2])) {
            throw new TrackingException('forbidden', 'Seu acesso não inclui este relatório.', 403);
        }
        $r = $this->{'r_'.$key}($m, $from, $to);
        $cols = $r['columns'];
        if (! $m->can('costs.view')) { // custo e margem nunca saem sem a permissão
            $cols = array_values(array_filter($cols, fn ($c) => empty($c['cost'])));
        }
        $keys = array_column($cols, 'key');
        $rows = array_map(fn ($row) => array_intersect_key($row, array_flip($keys)), $r['rows']);
        $period = $def[3] ? ' — '.Report::text($from, 'date').' a '.Report::text($to, 'date') : '';

        return ['key' => $key, 'title' => $def[0].$period, 'label' => $def[0], 'group' => $def[1], 'from' => $def[3] ? $from : null, 'to' => $def[3] ? $to : null, 'columns' => $cols, 'rows' => $rows,
            'totals' => ($r['no_totals'] ?? false) || ! $rows ? null : Report::totals($cols, $rows), 'notes' => $r['notes'] ?? [], 'generated_at' => now()->toIso8601String()];
    }

    private function names(array $userIds): array
    {
        return User::whereIn('id', array_filter($userIds))->pluck('name', 'id')->all();
    }

    private function orders(int $ws, string $from, string $to)
    {
        return Order::where('workshop_id', $ws)->whereIn('status', self::SOLD)->whereNull('digital_product_id')->whereBetween('paid_at', [$from.' 00:00:00', $to.' 23:59:59']);
    }

    private function pos(int $ws, string $from, string $to)
    {
        return PosSale::where('workshop_id', $ws)->where('status', 'completed')->whereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59']);
    }

    // ------------------------------------------------------------------ vendas

    private function r_sales_period(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        foreach ($this->orders($m->workshop_id, $from, $to)->get(['paid_at', 'total_cents']) as $o) {
            $d = $o->paid_at->toDateString();
            $by[$d] ??= ['date' => $d, 'orders' => 0, 'orders_cents' => 0, 'pos' => 0, 'pos_cents' => 0];
            $by[$d]['orders']++;
            $by[$d]['orders_cents'] += (int) $o->total_cents;
        }
        foreach ($this->pos($m->workshop_id, $from, $to)->get(['completed_at', 'total_cents']) as $s) {
            $d = $s->completed_at->toDateString();
            $by[$d] ??= ['date' => $d, 'orders' => 0, 'orders_cents' => 0, 'pos' => 0, 'pos_cents' => 0];
            $by[$d]['pos']++;
            $by[$d]['pos_cents'] += (int) $s->total_cents;
        }
        ksort($by);

        return ['columns' => [self::c('date', 'Dia', 'date'), self::c('orders', 'Pedidos', 'int'), self::c('orders_cents', 'Valor dos pedidos', 'money'), self::c('pos', 'Vendas de balcão', 'int'),
            self::c('pos_cents', 'Valor do balcão', 'money'), self::c('total_cents', 'Total', 'money')],
            'rows' => array_values(array_map(fn ($r) => $r + ['total_cents' => $r['orders_cents'] + $r['pos_cents']], $by)), 'notes' => ['Pedidos pela data do pagamento; balcão pela data da venda.']];
    }

    private function r_sales_seller(WorkshopMember $m, string $from, string $to): array
    {
        $rows = collect(app(FinanceService::class)->commissions($m->workshop_id, $from, $to))->map(fn ($r) => ['name' => $r['name'], 'pos' => $r['pos_count'], 'pos_cents' => $r['pos_cents'],
            'orders' => $r['orders_count'], 'orders_cents' => $r['orders_cents'], 'total_cents' => $r['pos_cents'] + $r['orders_cents']])->sortByDesc('total_cents')->values()->all();

        return ['columns' => [self::c('name', 'Vendedor'), self::c('pos', 'Vendas de balcão', 'int'), self::c('pos_cents', 'Valor do balcão', 'money'), self::c('orders', 'Pedidos', 'int'),
            self::c('orders_cents', 'Valor dos pedidos', 'money'), self::c('total_cents', 'Total', 'money')], 'rows' => $rows, 'notes' => ['Só vendas com vendedor informado.']];
    }

    private function r_sales_customer(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        $add = function (string $name, string $date, int $cents) use (&$by) {
            $by[$name] ??= ['name' => $name, 'count' => 0, 'total_cents' => 0, 'last' => $date];
            $by[$name]['count']++;
            $by[$name]['total_cents'] += $cents;
            $by[$name]['last'] = max($by[$name]['last'], $date);
        };
        $orders = $this->orders($m->workshop_id, $from, $to)->get(['customer_user_id', 'paid_at', 'total_cents']);
        $users = $this->names($orders->pluck('customer_user_id')->all());
        foreach ($orders as $o) {
            $add($users[$o->customer_user_id] ?? 'Cliente sem nome', $o->paid_at->toDateString(), (int) $o->total_cents);
        }
        $pos = $this->pos($m->workshop_id, $from, $to)->get(['customer_id', 'completed_at', 'total_cents']);
        $custs = Customer::whereIn('id', $pos->pluck('customer_id')->filter())->pluck('name', 'id');
        foreach ($pos as $s) {
            $add($custs[$s->customer_id] ?? 'Balcão sem cliente identificado', $s->completed_at->toDateString(), (int) $s->total_cents);
        }

        return ['columns' => [self::c('name', 'Cliente'), self::c('count', 'Compras', 'int'), self::c('total_cents', 'Total', 'money'), self::c('avg_cents', 'Ticket médio', 'money', ['no_total' => true]),
            self::c('last', 'Última compra', 'date')], 'rows' => collect($by)->map(fn ($r) => $r + ['avg_cents' => intdiv($r['total_cents'], max(1, $r['count']))])->sortByDesc('total_cents')->values()->all()];
    }

    /** Itens vendidos (balcão por produto; pedidos por descrição do item). */
    private function productSales(int $ws, string $from, string $to): array
    {
        $by = [];
        $sales = $this->pos($ws, $from, $to)->pluck('id');
        $items = PosSaleItem::whereIn('sale_id', $sales)->get(['product_id', 'description', 'quantity', 'returned_quantity', 'total_cents', 'cost_cents']);
        $products = Product::whereIn('id', $items->pluck('product_id')->filter())->pluck('name', 'id');
        foreach ($items as $i) {
            $k = $i->product_id ? 'p'.$i->product_id : 'd'.mb_strtolower((string) $i->description);
            $by[$k] ??= ['key' => $k, 'name' => $products[$i->product_id] ?? (string) $i->description, 'origin' => 'Balcão', 'quantity' => 0, 'total_cents' => 0, 'cost_cents' => 0, 'cost_missing' => false];
            $by[$k]['quantity'] += (float) $i->quantity - (float) ($i->returned_quantity ?? 0);
            $by[$k]['total_cents'] += (int) $i->total_cents;
            $i->cost_cents === null ? $by[$k]['cost_missing'] = true : $by[$k]['cost_cents'] += (int) $i->cost_cents;
        }
        $orderIds = $this->orders($ws, $from, $to)->pluck('id');
        foreach (OrderItem::whereIn('order_id', $orderIds)->get(['description', 'quantity', 'total_cents']) as $i) {
            $k = 'o'.mb_strtolower((string) $i->description);
            $by[$k] ??= ['key' => $k, 'name' => (string) $i->description, 'origin' => 'Pedido', 'quantity' => 0, 'total_cents' => 0, 'cost_cents' => 0, 'cost_missing' => true];
            $by[$k]['quantity'] += (float) $i->quantity;
            $by[$k]['total_cents'] += (int) $i->total_cents;
        }

        return array_values($by);
    }

    private function r_sales_product(WorkshopMember $m, string $from, string $to): array
    {
        $rows = collect($this->productSales($m->workshop_id, $from, $to))->map(fn ($r) => ['name' => $r['name'], 'origin' => $r['origin'], 'quantity' => round($r['quantity'], 3), 'total_cents' => $r['total_cents'],
            'cost_cents' => $r['cost_missing'] ? null : $r['cost_cents'], 'margin_pct' => ! $r['cost_missing'] && $r['total_cents'] > 0 ? round(($r['total_cents'] - $r['cost_cents']) * 100 / $r['total_cents'], 1) : null])
            ->sortByDesc('total_cents')->values()->all();

        return ['columns' => [self::c('name', 'Produto ou item'), self::c('origin', 'Origem'), self::c('quantity', 'Quantidade', 'num'), self::c('total_cents', 'Vendido', 'money'),
            self::c('cost_cents', 'Custo', 'money', ['cost' => true]), self::c('margin_pct', 'Margem', 'pct', ['cost' => true])], 'rows' => $rows,
            'notes' => ['Itens de pedido sob medida não têm custo por item: veja Lucratividade.']];
    }

    private function r_sales_channel(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        foreach ($this->orders($m->workshop_id, $from, $to)->get(['channel', 'total_cents']) as $o) {
            $c = $o->channel ?: 'marketplace';
            $by[$c] ??= ['channel' => McCatalog::SALES_CHANNELS[$c] ?? $c, 'count' => 0, 'total_cents' => 0];
            $by[$c]['count']++;
            $by[$c]['total_cents'] += (int) $o->total_cents;
        }
        $pos = $this->pos($m->workshop_id, $from, $to);
        if ($n = (clone $pos)->count()) {
            $by['pos'] = ['channel' => McCatalog::SALES_CHANNELS['pos'], 'count' => $n, 'total_cents' => (int) $pos->sum('total_cents')];
        }
        $total = array_sum(array_column($by, 'total_cents'));

        return ['columns' => [self::c('channel', 'Canal'), self::c('count', 'Vendas', 'int'), self::c('total_cents', 'Total', 'money'), self::c('share_pct', 'Participação', 'pct')],
            'rows' => collect($by)->map(fn ($r) => $r + ['share_pct' => $total ? round($r['total_cents'] * 100 / $total, 1) : null])->sortByDesc('total_cents')->values()->all()];
    }

    private function r_abc(WorkshopMember $m, string $from, string $to): array
    {
        $abc = Report::abc(array_map(fn ($r) => ['key' => $r['key'], 'label' => $r['name'].' ('.$r['origin'].')', 'value' => $r['total_cents']], $this->productSales($m->workshop_id, $from, $to)));

        return ['columns' => [self::c('class', 'Classe'), self::c('label', 'Produto ou item'), self::c('value', 'Vendido', 'money'), self::c('share_pct', 'Participação', 'pct'), self::c('cumulative_pct', 'Acumulado', 'pct')],
            'rows' => array_map(fn ($r) => array_diff_key($r, ['key' => 1]), $abc), 'notes' => ['A = itens que somam até 80% das vendas; B = até 95%; C = o restante.']];
    }

    private function r_commissions(WorkshopMember $m, string $from, string $to): array
    {
        $chart = ChartAccount::where('workshop_id', $m->workshop_id)->where('code', '4.05')->value('id');
        $tx = FinancialTransaction::where('workshop_id', $m->workshop_id)->where('kind', 'payable')->whereNotIn('status', ['cancelled', 'reversed'])
            ->where(fn ($q) => $q->where('chart_account_id', $chart ?? 0)->orWhere(fn ($x) => $x->whereLikeText('description', 'Comissão%')))
            ->whereBetween(\Illuminate\Support\Facades\DB::raw('coalesce(competence_on, due_on)'), [$from, $to])->orderBy('due_on')->get();
        $rows = $tx->map(fn ($t) => ['who' => $t->counterparty, 'description' => $t->description, 'origin' => 'Financeiro', 'due_on' => $t->due_on?->toDateString(), 'amount_cents' => (int) $t->amount_cents,
            'status' => ['open' => 'Em aberto', 'partial' => 'Parcial', 'paid' => 'Pago'][$t->status] ?? $t->status])->all();
        $bon = EmployeeBonus::where('workshop_id', $m->workshop_id)->where('kind', 'commission')->whereIn('status', ['approved'])->whereBetween('month', [substr($from, 0, 7), substr($to, 0, 7)])->get();
        $emps = Employee::whereIn('id', $bon->pluck('employee_id'))->pluck('name', 'id');
        foreach ($bon as $b) {
            $rows[] = ['who' => $emps[$b->employee_id] ?? '—', 'description' => $b->description, 'origin' => 'Pessoas (não lançada)', 'due_on' => null, 'amount_cents' => (int) $b->amount_cents, 'status' => 'Aprovada'];
        }

        return ['columns' => [self::c('who', 'Vendedor'), self::c('description', 'Descrição'), self::c('origin', 'Origem'), self::c('due_on', 'Vencimento', 'date'), self::c('amount_cents', 'Valor', 'money'),
            self::c('status', 'Situação')], 'rows' => $rows, 'notes' => ['Comissões lançadas no financeiro (conta 4.05) e comissões aprovadas em Pessoas ainda não lançadas.']];
    }

    // ------------------------------------------------------------------ financeiro

    private function r_revenue(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        $mk = fn (string $d) => substr($d, 0, 7);
        foreach ($this->orders($m->workshop_id, $from, $to)->get(['paid_at', 'total_cents']) as $o) {
            $by[$mk($o->paid_at->toDateString())]['sold'] = ($by[$mk($o->paid_at->toDateString())]['sold'] ?? 0) + (int) $o->total_cents;
        }
        foreach ($this->pos($m->workshop_id, $from, $to)->get(['completed_at', 'total_cents']) as $s) {
            $by[$mk($s->completed_at->toDateString())]['sold'] = ($by[$mk($s->completed_at->toDateString())]['sold'] ?? 0) + (int) $s->total_cents;
        }
        foreach (app(FinanceService::class)->cashMovements($m->workshop_id, $from, $to) as $r) {
            $k = $r['kind'] === 'receivable' ? 'in' : 'out';
            $by[$mk($r['date'])][$k] = ($by[$mk($r['date'])][$k] ?? 0) + $r['cents'];
        }
        ksort($by);

        return ['columns' => [self::c('month', 'Mês'), self::c('sold', 'Vendido', 'money'), self::c('in', 'Recebido', 'money'), self::c('out', 'Pago', 'money'), self::c('result', 'Resultado de caixa', 'money')],
            'rows' => collect($by)->map(fn ($v, $k) => ['month' => substr($k, 5, 2).'/'.substr($k, 0, 4), 'sold' => $v['sold'] ?? 0, 'in' => $v['in'] ?? 0, 'out' => $v['out'] ?? 0,
                'result' => ($v['in'] ?? 0) - ($v['out'] ?? 0)])->values()->all(), 'notes' => ['Vendido = pedidos pagos e vendas de balcão. Recebido e pago = movimentos de caixa do financeiro.']];
    }

    private function r_profitability(WorkshopMember $m, string $from, string $to): array
    {
        $rows = collect(app(CostingService::class)->profitability($m->workshop_id, $from, $to)['orders'])->map(fn ($o) => ['order' => $o['order'], 'project' => $o['project'], 'category' => $o['category'],
            'price' => $o['price'], 'cost' => $o['cost'], 'profit' => $o['profit'], 'margin_pct' => $o['margin_pct'], 'complete' => $o['incomplete'] ? 'Incompleto' : 'Completo'])->sortByDesc('profit')->values()->all();

        return ['columns' => [self::c('order', 'Pedido'), self::c('project', 'Projeto'), self::c('category', 'Tipo de móvel'), self::c('price', 'Preço', 'money'), self::c('cost', 'Custo real', 'money', ['cost' => true]),
            self::c('profit', 'Lucro', 'money', ['cost' => true]), self::c('margin_pct', 'Margem', 'pct', ['cost' => true]), self::c('complete', 'Custo')], 'rows' => $rows,
            'notes' => ['Custo real pelo custeio de cada projeto (chapas, fitas, ferragens, horas, terceiros, retrabalho, frete, comissões, impostos e indiretos). "Incompleto" = faltou preço ou custo/hora; nada é estimado.']];
    }

    private function r_cash_flow(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        foreach (app(FinanceService::class)->cashMovements($m->workshop_id, $from, $to) as $r) {
            $by[$r['date']] ??= ['date' => $r['date'], 'in' => 0, 'out' => 0];
            $by[$r['date']][$r['kind'] === 'receivable' ? 'in' : 'out'] += $r['cents'];
        }
        ksort($by);
        $acc = 0;
        $rows = [];
        foreach ($by as $r) {
            $acc += $r['in'] - $r['out'];
            $rows[] = $r + ['net' => $r['in'] - $r['out'], 'accumulated' => $acc];
        }

        return ['columns' => [self::c('date', 'Dia', 'date'), self::c('in', 'Entradas', 'money'), self::c('out', 'Saídas', 'money'), self::c('net', 'Saldo do dia', 'money'),
            self::c('accumulated', 'Acumulado no período', 'money', ['no_total' => true])], 'rows' => $rows, 'notes' => ['Realizado. A previsão dos próximos dias está em Financeiro › Fluxo de caixa.']];
    }

    private function titles(WorkshopMember $m, string $kind, string $from, string $to): array
    {
        $l = app(FinanceService::class)->list($m->workshop_id, ['kind' => $kind, 'from' => $from, 'to' => $to]);

        return ['columns' => [self::c('due_on', 'Vencimento', 'date'), self::c('description', 'Descrição'), self::c('counterparty', $kind === 'payable' ? 'Fornecedor/credor' : 'Cliente'),
            self::c('chart', 'Conta'), self::c('amount_cents', 'Valor', 'money'), self::c('paid_cents', 'Pago', 'money'), self::c('open_cents', 'Em aberto', 'money'), self::c('state_label', 'Situação')],
            'rows' => array_values(array_map(fn ($t) => ['due_on' => $t['due_on'], 'description' => $t['description'], 'counterparty' => $t['counterparty'], 'chart' => $t['chart'], 'amount_cents' => $t['amount_cents'],
                'paid_cents' => $t['paid_cents'], 'open_cents' => $t['open_cents'], 'state_label' => $t['state_label']], array_filter($l['rows'], fn ($t) => ! in_array($t['status'], ['cancelled', 'reversed', 'renegotiated'], true)))),
            'notes' => ['Títulos com vencimento no período (cancelados, estornados e renegociados ficam de fora).']];
    }

    private function r_payables(WorkshopMember $m, string $from, string $to): array
    {
        return $this->titles($m, 'payable', $from, $to);
    }

    private function r_receivables(WorkshopMember $m, string $from, string $to): array
    {
        return $this->titles($m, 'receivable', $from, $to);
    }

    private function r_delinquency(WorkshopMember $m, string $from, string $to): array
    {
        $d = app(FinanceService::class)->delinquency($m->workshop_id);
        $today = today();

        return ['columns' => [self::c('counterparty', 'Cliente'), self::c('count', 'Parcelas', 'int'), self::c('open_cents', 'Em aberto', 'money'), self::c('oldest_due', 'Vencida desde', 'date'), self::c('days', 'Dias de atraso', 'int', ['no_total' => true])],
            'rows' => array_map(fn ($c) => ['counterparty' => $c['counterparty'], 'count' => $c['count'], 'open_cents' => $c['open_cents'], 'oldest_due' => $c['oldest_due'],
                'days' => (int) \Carbon\Carbon::parse($c['oldest_due'])->diffInDays($today)], $d['customers']),
            'notes' => ['Por idade: '.implode(' · ', array_map(fn ($k, $l) => "{$l}: R$ ".Report::text($d['aging']['cents'][$k] ?? 0, 'money').' ('.($d['aging']['count'][$k] ?? 0).')',
                ['1_30', '31_60', '61_90', '90_plus'], ['1 a 30 dias', '31 a 60', '61 a 90', 'mais de 90'])).'.']];
    }

    private function r_fiscal_documents(WorkshopMember $m, string $from, string $to): array
    {
        $docs = FiscalDocument::where('workshop_id', $m->workshop_id)->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('id')->get();

        return ['columns' => [self::c('date', 'Data', 'date'), self::c('model', 'Modelo'), self::c('number', 'Número'), self::c('status', 'Situação'), self::c('total_cents', 'Valor', 'money'), self::c('access_key', 'Chave de acesso')],
            'rows' => $docs->map(fn ($d) => ['date' => $d->created_at?->toDateString(), 'model' => strtoupper((string) $d->model), 'number' => $d->number ? $d->series.'/'.$d->number : '—',
                'status' => ['draft' => 'Rascunho (não emitido)', 'invalid' => 'Com pendências', 'ready' => 'Pronto (não emitido)', 'authorized' => 'Autorizado', 'rejected' => 'Rejeitado', 'cancelled' => 'Cancelado'][$d->status] ?? $d->status,
                'total_cents' => (int) $d->total_cents, 'access_key' => $d->access_key])->all(),
            'notes' => [config('onibus.marcenaria.fiscal_enabled') ? 'Só "Autorizado" tem valor fiscal.' : 'A emissão fiscal está desligada: nenhum documento listado aqui tem valor fiscal.']];
    }

    // ------------------------------------------------------------------ estoque

    private function itemNames($items): array
    {
        return ['product' => Product::whereIn('id', $items->where('item_type', 'product')->pluck('item_id'))->pluck('name', 'id'),
            'material' => Material::whereIn('id', $items->where('item_type', 'material')->pluck('item_id'))->pluck('name', 'id'),
            'hardware' => HardwareItem::whereIn('id', $items->where('item_type', 'hardware')->pluck('item_id'))->pluck('name', 'id')];
    }

    private const ITEM_TYPES = ['hardware' => 'Ferragem', 'material' => 'Material', 'product' => 'Produto'];

    private function r_stock(WorkshopMember $m, string $from, string $to): array
    {
        $items = Inventory::where('workshop_id', $m->workshop_id)->orderBy('item_type')->orderBy('id')->get();
        $names = $this->itemNames($items);

        return ['columns' => [self::c('name', 'Item'), self::c('type', 'Tipo'), self::c('quantity', 'Saldo', 'num', ['no_total' => true]), self::c('unit', 'Unidade'), self::c('min', 'Mínimo', 'num', ['no_total' => true]),
            self::c('situation', 'Situação'), self::c('location', 'Local'), self::c('value_cents', 'Valor em estoque', 'money', ['cost' => true])],
            'rows' => $items->map(fn ($i) => ['name' => $names[$i->item_type][$i->item_id] ?? '—', 'type' => self::ITEM_TYPES[$i->item_type] ?? $i->item_type, 'quantity' => (float) $i->quantity, 'unit' => $i->unit,
                'min' => $i->min_quantity, 'situation' => $i->quantity < 0 ? 'Negativo' : ($i->min_quantity !== null && $i->quantity <= $i->min_quantity ? 'Repor' : 'Ok'), 'location' => $i->location,
                'value_cents' => $i->avg_cost_cents !== null && $i->quantity > 0 ? (int) round($i->quantity * $i->avg_cost_cents) : null])->all(),
            'notes' => ['Chapas inteiras com etiqueta (CH-) e sobras (SB-) estão em Chapas e sobras. Valor = saldo × custo médio (vazio se sem custo).']];
    }

    private function r_inventory(WorkshopMember $m, string $from, string $to): array
    {
        $counts = StockCount::where('workshop_id', $m->workshop_id)->where('status', 'closed')->whereBetween('closed_at', [$from.' 00:00:00', $to.' 23:59:59'])->get()->keyBy('id');
        $lines = StockCountItem::whereIn('count_id', $counts->keys())->get();
        $inv = Inventory::whereIn('id', $lines->pluck('inventory_id'))->get()->keyBy('id');
        $names = $this->itemNames($inv);

        return ['columns' => [self::c('date', 'Contagem', 'date'), self::c('name', 'Item'), self::c('expected', 'Sistema', 'num', ['no_total' => true]), self::c('counted', 'Contado', 'num', ['no_total' => true]),
            self::c('diff', 'Diferença', 'num'), self::c('diff_cents', 'Diferença em valor', 'money', ['cost' => true])],
            'rows' => $lines->map(function ($l) use ($counts, $inv, $names) {
                $i = $inv[$l->inventory_id] ?? null;
                $diff = $l->counted === null ? null : round((float) $l->counted - (float) $l->expected, 3);

                return ['date' => $counts[$l->count_id]->closed_at?->toDateString(), 'name' => $i ? ($names[$i->item_type][$i->item_id] ?? '—') : '—', 'expected' => (float) $l->expected,
                    'counted' => $l->counted === null ? null : (float) $l->counted, 'diff' => $diff, 'diff_cents' => $diff !== null && $i?->avg_cost_cents !== null ? (int) round($diff * $i->avg_cost_cents) : null];
            })->values()->all(), 'notes' => ['Contagens fechadas no período.']];
    }

    /** Saídas por item no período + saldo no início (saldo atual menos tudo que moveu desde o início). */
    private function flows(int $ws, ?string $type, string $from, string $to): array
    {
        $items = Inventory::where('workshop_id', $ws)->when($type, fn ($q) => $q->where('item_type', $type))->get()->keyBy('id');
        $mov = InventoryMovement::whereIn('inventory_id', $items->keys())->where('created_at', '>=', $from.' 00:00:00')->get();
        $names = $this->itemNames($items);
        $out = [];
        foreach ($items as $id => $i) {
            $period = $mov->where('inventory_id', $id)->filter(fn ($x) => $x->created_at->toDateTimeString() <= $to.' 23:59:59');
            $after = $mov->where('inventory_id', $id)->filter(fn ($x) => $x->created_at->toDateTimeString() > $to.' 23:59:59');
            $end = (float) $i->quantity - (float) $after->sum('quantity');
            $start = $end - (float) $period->sum('quantity');
            $out[] = ['id' => $id, 'name' => $names[$i->item_type][$i->item_id] ?? '—', 'type' => $i->item_type, 'unit' => $i->unit, 'start' => round($start, 3), 'end' => round($end, 3),
                'in' => round((float) $period->where('kind', 'in')->sum('quantity'), 3), 'out' => round(-(float) $period->where('kind', 'out')->sum('quantity'), 3), 'avg_cost' => $i->avg_cost_cents];
        }

        return $out;
    }

    private function r_turnover(WorkshopMember $m, string $from, string $to): array
    {
        $days = (int) \Carbon\Carbon::parse($from)->diffInDays(\Carbon\Carbon::parse($to)) + 1;
        $rows = collect($this->flows($m->workshop_id, null, $from, $to))->map(function ($f) use ($days) {
            $t = Report::turnover($f['out'], ($f['start'] + $f['end']) / 2, $f['end'], $days);

            return ['name' => $f['name'], 'type' => self::ITEM_TYPES[$f['type']] ?? $f['type'], 'out' => $f['out'], 'avg' => round(($f['start'] + $f['end']) / 2, 3), 'turnover' => $t['turnover'],
                'coverage' => $t['coverage_days'], 'situation' => $f['out'] <= 0 ? 'Parado' : (($t['coverage_days'] ?? 0) < 15 ? 'Repor logo' : 'Ok')];
        })->sortByDesc('turnover')->values()->all();

        return ['columns' => [self::c('name', 'Item'), self::c('type', 'Tipo'), self::c('out', 'Saída no período', 'num'), self::c('avg', 'Estoque médio', 'num', ['no_total' => true]),
            self::c('turnover', 'Giro', 'num', ['no_total' => true]), self::c('coverage', 'Cobertura (dias)', 'int', ['no_total' => true]), self::c('situation', 'Situação')], 'rows' => $rows,
            'notes' => ['Giro = saída ÷ estoque médio (início e fim do período). Cobertura = saldo ÷ saída média por dia.']];
    }

    private function consumption(WorkshopMember $m, string $type, string $from, string $to): array
    {
        $rows = collect($this->flows($m->workshop_id, $type, $from, $to))->filter(fn ($f) => $f['out'] > 0 || $f['in'] > 0)->map(fn ($f) => ['name' => $f['name'], 'unit' => $f['unit'], 'in' => $f['in'],
            'out' => $f['out'], 'end' => $f['end'], 'cost_cents' => $f['avg_cost'] !== null ? (int) round($f['out'] * $f['avg_cost']) : null])->sortByDesc('out')->values()->all();

        return ['columns' => [self::c('name', $type === 'material' ? 'Material' : 'Ferragem'), self::c('unit', 'Unidade'), self::c('in', 'Entradas', 'num'), self::c('out', 'Consumo', 'num'),
            self::c('end', 'Saldo no fim', 'num', ['no_total' => true]), self::c('cost_cents', 'Custo do consumo', 'money', ['cost' => true])], 'rows' => $rows,
            'notes' => [$type === 'material' ? 'Materiais controlados em quantidade. Chapas etiquetadas consumidas aparecem em Aproveitamento de chapas.' : 'Saídas de ferragens do estoque (produção, balcão e ajustes).']];
    }

    private function r_material_consumption(WorkshopMember $m, string $from, string $to): array
    {
        return $this->consumption($m, 'material', $from, $to);
    }

    private function r_hardware_consumption(WorkshopMember $m, string $from, string $to): array
    {
        return $this->consumption($m, 'hardware', $from, $to);
    }

    // ------------------------------------------------------------------ chapas

    private function plans(int $ws, string $from, string $to)
    {
        return CuttingPlan::where('workshop_id', $ws)->where('status', 'final')->whereBetween('finalized_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('finalized_at')->get();
    }

    private function r_sheet_utilization(WorkshopMember $m, string $from, string $to): array
    {
        $plans = $this->plans($m->workshop_id, $from, $to);
        $versions = \App\Domains\Marcenaria\Models\ProjectVersion::whereIn('id', $plans->pluck('project_version_id'))->pluck('project_id', 'id');
        $titles = Project::whereIn('id', $versions->values())->pluck('title', 'id');

        return ['columns' => [self::c('date', 'Finalizado', 'date'), self::c('project', 'Projeto'), self::c('sheets', 'Chapas', 'int'), self::c('used', 'Área usada (m²)', 'num'), self::c('waste', 'Sobra/perda (m²)', 'num'),
            self::c('util', 'Aproveitamento', 'pct')],
            'rows' => $plans->map(fn ($p) => ['date' => $p->finalized_at?->toDateString(), 'project' => $titles[$versions[$p->project_version_id] ?? 0] ?? '—', 'sheets' => (int) $p->sheets_count,
                'used' => round($p->used_area_mm2 / 1e6, 2), 'waste' => round($p->waste_area_mm2 / 1e6, 2), 'util' => $p->utilization !== null ? round((float) $p->utilization, 1) : null])->all(),
            'notes' => $plans->isEmpty() ? [] : ['Aproveitamento médio ponderado: '.Report::text($plans->sum('used_area_mm2') * 100 / max(1, $plans->sum('used_area_mm2') + $plans->sum('waste_area_mm2')), 'pct').'.']];
    }

    private function r_waste(WorkshopMember $m, string $from, string $to): array
    {
        $by = [];
        foreach ($this->plans($m->workshop_id, $from, $to) as $p) {
            $k = $p->finalized_at->format('Y-m');
            $by[$k] ??= ['month' => $p->finalized_at->format('m/Y'), 'sheets' => 0, 'used' => 0.0, 'waste' => 0.0, 'saved' => 0, 'discarded' => 0, 'discarded_m2' => 0.0];
            $by[$k]['sheets'] += (int) $p->sheets_count;
            $by[$k]['used'] += $p->used_area_mm2 / 1e6;
            $by[$k]['waste'] += $p->waste_area_mm2 / 1e6;
        }
        foreach (Offcut::where('workshop_id', $m->workshop_id)->where('status', 'discarded')->whereBetween('discarded_at', [$from.' 00:00:00', $to.' 23:59:59'])->get() as $o) {
            $k = $o->discarded_at->format('Y-m');
            $by[$k] ??= ['month' => $o->discarded_at->format('m/Y'), 'sheets' => 0, 'used' => 0.0, 'waste' => 0.0, 'saved' => 0, 'discarded' => 0, 'discarded_m2' => 0.0];
            $by[$k]['discarded']++;
            $by[$k]['discarded_m2'] += $o->length_mm * $o->width_mm / 1e6;
        }
        ksort($by);

        return ['columns' => [self::c('month', 'Mês'), self::c('sheets', 'Chapas cortadas', 'int'), self::c('used', 'Usado (m²)', 'num'), self::c('waste', 'Sobra/perda do corte (m²)', 'num'),
            self::c('waste_pct', 'Perda', 'pct'), self::c('discarded', 'Sobras descartadas', 'int'), self::c('discarded_m2', 'Descartado (m²)', 'num')],
            'rows' => array_values(array_map(fn ($r) => ['month' => $r['month'], 'sheets' => $r['sheets'], 'used' => round($r['used'], 2), 'waste' => round($r['waste'], 2),
                'waste_pct' => $r['used'] + $r['waste'] > 0 ? round($r['waste'] * 100 / ($r['used'] + $r['waste']), 1) : null, 'discarded' => $r['discarded'], 'discarded_m2' => round($r['discarded_m2'], 2)], $by)),
            'notes' => ['Sobra/perda do corte inclui retalhos guardados como sobra (que voltam a ser usados) — veja Sobras reaproveitadas.']];
    }

    private function r_offcuts_reused(WorkshopMember $m, string $from, string $to): array
    {
        $used = Offcut::where('workshop_id', $m->workshop_id)->where('status', 'used')->whereNotNull('used_plan_id')->whereBetween('updated_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('updated_at')->get();
        $mats = Material::whereIn('id', $used->pluck('material_id'))->pluck('name', 'id');
        $s = app(StockService::class)->savings($m->workshop_id, $from, $to);

        return ['columns' => [self::c('date', 'Usada em', 'date'), self::c('code', 'Sobra'), self::c('material', 'Material'), self::c('size', 'Medida (mm)'), self::c('area', 'Área (m²)', 'num'),
            self::c('cost_cents', 'Custo da sobra', 'money', ['cost' => true])],
            'rows' => $used->map(fn ($o) => ['date' => $o->updated_at?->toDateString(), 'code' => $o->code, 'material' => $mats[$o->material_id] ?? '—', 'size' => "{$o->length_mm} × {$o->width_mm} × {$o->thickness_mm}",
                'area' => round($o->length_mm * $o->width_mm / 1e6, 3), 'cost_cents' => $o->cost_cents])->all(),
            'notes' => ['Economia líquida no período: '.Report::text($s['net_savings_cents'], 'money').' (chapa nova evitada '.Report::text($s['avoided_cents'], 'money').' − custo das sobras '.Report::text($s['offcut_cost_cents'], 'money').').'
                .($s['unpriced'] ? " {$s['unpriced']} sobra(s) sem preço de material ficaram fora da conta." : '')]];
    }

    // ------------------------------------------------------------------ produção

    private function r_production(WorkshopMember $m, string $from, string $to): array
    {
        $pos = ProductionOrder::where('workshop_id', $m->workshop_id)->whereNotNull('finished_at')->whereBetween('finished_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('finished_at')->get();
        $titles = Project::whereIn('id', $pos->pluck('project_id')->filter())->pluck('title', 'id');

        return ['columns' => [self::c('code', 'Ordem'), self::c('project', 'Projeto'), self::c('started', 'Início', 'date'), self::c('finished', 'Fim', 'date'), self::c('lead', 'Dias de produção', 'int', ['no_total' => true]),
            self::c('due', 'Prazo', 'date'), self::c('late', 'Dias de atraso', 'int', ['no_total' => true])],
            'rows' => $pos->map(fn ($p) => ['code' => $p->code, 'project' => $titles[$p->project_id] ?? '—', 'started' => $p->started_at?->toDateString(), 'finished' => $p->finished_at?->toDateString(),
                'lead' => $p->started_at ? (int) $p->started_at->copy()->startOfDay()->diffInDays($p->finished_at->copy()->startOfDay()) : null, 'due' => $p->due_on?->toDateString(),
                'late' => $p->due_on && $p->finished_at->toDateString() > $p->due_on->toDateString() ? (int) $p->due_on->diffInDays($p->finished_at->copy()->startOfDay()) : 0])->all(),
            'notes' => ['Ordens de produção concluídas no período.']];
    }

    private function r_productivity(WorkshopMember $m, string $from, string $to): array
    {
        $p = app(WorkforceService::class)->productivity($m, $from, $to);

        return ['columns' => [self::c('name', 'Colaborador'), self::c('role', 'Função'), self::c('hours', 'Horas aprovadas', 'num'), self::c('util', 'Ocupação', 'pct'), self::c('pcp', 'Etapas do PCP', 'int'),
            self::c('deliveries', 'Entregas/montagens', 'int'), self::c('tickets', 'Chamados resolvidos', 'int'), self::c('sales', 'Vendido', 'money'), self::c('cost', 'Custo das horas', 'money', ['cost' => true])],
            'rows' => array_map(fn ($r) => ['name' => $r['name'], 'role' => $r['job_role_label'], 'hours' => round($r['logged_minutes'] / 60, 2), 'util' => $r['utilization_bp'] !== null ? $r['utilization_bp'] / 100 : null,
                'pcp' => $r['pcp_operations'], 'deliveries' => $r['deliveries'], 'tickets' => $r['tickets_resolved'], 'sales' => $r['sales_cents'], 'cost' => $r['labor_cost_cents'] ?? null], $p['rows']),
            'notes' => [$p['note'], 'Jornada no período: '.Report::text(round($p['available_minutes'] / 60, 1), 'num').' h por pessoa.']];
    }

    private function r_machine_hours(WorkshopMember $m, string $from, string $to): array
    {
        $ops = ProductionOperation::where('workshop_id', $m->workshop_id)->where('status', 'done')->whereNotNull('work_center_id')->whereBetween('finished_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->selectRaw('work_center_id, count(*) as n, sum(coalesce(actual_minutes, 0)) as a, sum(coalesce(estimated_minutes, 0)) as e')->groupBy('work_center_id')->get()->keyBy('work_center_id');
        $centers = WorkCenter::where('workshop_id', $m->workshop_id)->orderBy('name')->get();

        return ['columns' => [self::c('name', 'Máquina/posto'), self::c('ops', 'Etapas', 'int'), self::c('hours', 'Horas reais', 'num'), self::c('est', 'Horas previstas', 'num'),
            self::c('eff', 'Real ÷ previsto', 'pct'), self::c('cost', 'Custo das horas', 'money', ['cost' => true])],
            'rows' => $centers->filter(fn ($c) => isset($ops[$c->id]))->map(function ($c) use ($ops) {
                $o = $ops[$c->id];

                return ['name' => $c->name, 'ops' => (int) $o->n, 'hours' => round($o->a / 60, 2), 'est' => round($o->e / 60, 2), 'eff' => $o->e > 0 ? round($o->a * 100 / $o->e, 1) : null,
                    'cost' => $c->hourly_cost_cents !== null ? Workforce::laborCost((int) $o->a, (int) $c->hourly_cost_cents) : null];
            })->values()->all(), 'notes' => ['Tempo apontado no Chão de fábrica. Acima de 100% = levou mais que o previsto.']];
    }

    private function r_rework(WorkshopMember $m, string $from, string $to): array
    {
        $ncs = Nonconformity::where('workshop_id', $m->workshop_id)->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->orderBy('id')->get();
        $pos = ProductionOrder::whereIn('id', $ncs->pluck('production_order_id')->filter())->pluck('code', 'id');

        return ['columns' => [self::c('date', 'Data', 'date'), self::c('code', 'NC'), self::c('order', 'Ordem'), self::c('cause', 'Causa'), self::c('severity', 'Gravidade'), self::c('scrap', 'Peça perdida'),
            self::c('minutes', 'Minutos de retrabalho', 'int'), self::c('cost', 'Custo', 'money', ['cost' => true]), self::c('status', 'Situação')],
            'rows' => $ncs->map(fn ($n) => ['date' => $n->created_at?->toDateString(), 'code' => $n->code, 'order' => $pos[$n->production_order_id] ?? '—', 'cause' => McCatalog::NC_CAUSES[$n->cause] ?? $n->cause,
                'severity' => ['low' => 'Baixa', 'medium' => 'Média', 'high' => 'Alta'][$n->severity] ?? $n->severity, 'scrap' => $n->scrap_piece ? 'Sim' : 'Não',
                'minutes' => (int) $n->labor_minutes, 'cost' => $n->cost_complete ? (int) $n->total_cost_cents : null, 'status' => $n->status === 'closed' ? 'Fechada' : 'Aberta'])->all(),
            'notes' => ['Custo vazio = não conformidade com custo incompleto.']];
    }

    // ------------------------------------------------------------------ pós-venda

    private function logistics(WorkshopMember $m, array $kinds, string $from, string $to): array
    {
        $list = Delivery::where('workshop_id', $m->workshop_id)->whereIn('kind', $kinds)->where(fn ($q) => $q->whereBetween('scheduled_start', [$from.' 00:00:00', $to.' 23:59:59'])
            ->orWhereBetween('completed_at', [$from.' 00:00:00', $to.' 23:59:59']))->orderBy('scheduled_start')->get();
        $orders = Order::whereIn('id', $list->pluck('order_id')->filter())->get(['id', 'code', 'customer_user_id'])->keyBy('id');
        $users = $this->names($orders->pluck('customer_user_id')->all());
        $onTime = $list->where('status', 'completed')->filter(fn ($x) => $x->scheduled_end === null || $x->completed_at <= $x->scheduled_end->copy()->addHours(2))->count();
        $done = $list->where('status', 'completed')->count();

        return ['columns' => [self::c('code', 'Código'), self::c('order', 'Pedido'), self::c('customer', 'Cliente'), self::c('kind', 'Tipo'), self::c('scheduled', 'Agendado', 'date'), self::c('status', 'Situação'),
            self::c('completed', 'Concluído', 'date'), self::c('minutes', 'Minutos no local', 'int'), self::c('rating', 'Nota', 'int', ['no_total' => true]), self::c('reason', 'Motivo (se falhou)')],
            'rows' => $list->map(fn ($x) => ['code' => $x->code, 'order' => $orders[$x->order_id]->code ?? '—', 'customer' => $users[$orders[$x->order_id]->customer_user_id ?? 0] ?? $x->contact_name,
                'kind' => McCatalog::DELIVERY_KINDS[$x->kind] ?? $x->kind, 'scheduled' => $x->scheduled_start?->toDateString(), 'status' => McCatalog::DELIVERY_STATUSES[$x->status] ?? $x->status,
                'completed' => $x->completed_at?->toDateString(), 'minutes' => $x->labor_minutes, 'rating' => $x->customer_rating, 'reason' => $x->failure_reason])->all(),
            'notes' => $done ? ["{$done} concluída(s), {$onTime} dentro do horário previsto (tolerância de 2 h); ".$list->where('status', 'failed')->count().' não realizada(s).'.
                (($avg = $list->whereNotNull('customer_rating')->avg('customer_rating')) ? ' Nota média '.Report::text(round($avg, 1), 'num').'.' : '')] : []];
    }

    private function r_deliveries(WorkshopMember $m, string $from, string $to): array
    {
        return $this->logistics($m, ['delivery'], $from, $to);
    }

    private function r_assemblies(WorkshopMember $m, string $from, string $to): array
    {
        return $this->logistics($m, ['installation', 'both'], $from, $to);
    }

    private function r_warranties(WorkshopMember $m, string $from, string $to): array
    {
        $ws = Warranty::where('workshop_id', $m->workshop_id)->where(fn ($q) => $q->whereBetween('starts_on', [$from, $to])->orWhereBetween('ends_on', [$from, $to])
            ->orWhere(fn ($x) => $x->where('starts_on', '<=', $from)->where('ends_on', '>=', $to)))->orderBy('ends_on')->get();
        $orders = Order::whereIn('id', $ws->pluck('order_id'))->get(['id', 'code', 'customer_user_id'])->keyBy('id');
        $users = $this->names($orders->pluck('customer_user_id')->all());
        $tickets = ServiceTicket::whereIn('order_id', $ws->pluck('order_id'))->selectRaw('order_id, count(*) as n, sum(case when under_warranty then 1 else 0 end) as w, sum(coalesce(total_cost_cents, 0)) as c')
            ->groupBy('order_id')->get()->keyBy('order_id');

        return ['columns' => [self::c('order', 'Pedido'), self::c('customer', 'Cliente'), self::c('starts', 'Início', 'date'), self::c('ends', 'Fim', 'date'), self::c('status', 'Situação'),
            self::c('tickets', 'Chamados', 'int'), self::c('covered', 'Cobertos pela garantia', 'int'), self::c('cost', 'Custo dos atendimentos', 'money', ['cost' => true])],
            'rows' => $ws->map(fn ($w) => ['order' => $orders[$w->order_id]->code ?? '—', 'customer' => $users[$orders[$w->order_id]->customer_user_id ?? 0] ?? '—', 'starts' => $w->starts_on?->toDateString(),
                'ends' => $w->ends_on?->toDateString(), 'status' => $w->ends_on && $w->ends_on->lt(today()) ? 'Encerrada' : ($w->status === 'active' ? 'Ativa' : $w->status),
                'tickets' => (int) ($tickets[$w->order_id]->n ?? 0), 'covered' => (int) ($tickets[$w->order_id]->w ?? 0), 'cost' => isset($tickets[$w->order_id]) ? (int) $tickets[$w->order_id]->c : 0])->all(),
            'notes' => ['Garantias vigentes em algum momento do período.']];
    }
}
