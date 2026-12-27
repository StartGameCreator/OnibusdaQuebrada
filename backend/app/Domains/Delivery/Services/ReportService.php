<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Números da loja e da plataforma, sempre de pedidos reais. Visitas são só somas do dia, sem saber quem visitou. */
class ReportService
{
    /** período => dias */
    public const PERIODS = ['today' => 1, 'week' => 7, 'month' => 30, 'year' => 365];

    public function bump(Store $s, string $field, Request $r): void
    {
        $agent = (string) $r->userAgent();
        if (! in_array($field, ['views', 'carts', 'whatsapp'], true) || $agent === '' || preg_match('/^whatsapp|bot|crawl|spider|facebookexternalhit/i', $agent)
            || ! Cache::add('dl:m:'.DlCatalog::hash('visit', "{$s->id}|{$field}|{$r->ip()}|{$agent}"), 1, 1800)) {
            return;
        }
        DB::table('dl_metrics')->upsert([['store_id' => $s->id, 'day' => Carbon::now($s->timezone)->format('Y-m-d'), $field => 1]], ['store_id', 'day'], [$field => DB::raw("dl_metrics.{$field} + 1")]);
    }

    /** @return array{0:Carbon, 1:Carbon} começo e fim em UTC, contados no fuso da loja */
    public static function range(string $period, string $tz): array
    {
        $end = Carbon::now($tz);

        return [$end->copy()->startOfDay()->subDays(self::PERIODS[$period] - 1)->utc(), $end->copy()->utc()];
    }

    /** Resumo do período. Faturamento = pedidos entregues e não devolvidos. $store null = plataforma inteira. */
    public function summary(?Store $store, string $period): array
    {
        $tz = $store?->timezone ?? 'America/Sao_Paulo';
        [$from, $to] = self::range($period, $tz);
        $year = $period === 'year';
        $series = [];
        for ($d = $from->copy()->tz($tz); $d->lte($to); $d->addDay()) {
            $series[$d->format($year ? 'Y-m' : 'Y-m-d')] ??= ['day' => $d->format($year ? 'Y-m' : 'Y-m-d'), 'orders' => 0, 'sales_cents' => 0];
        }
        $z = ['orders' => 0, 'delivered' => 0, 'cancelled' => 0, 'refunded' => 0, 'open' => 0, 'sales_cents' => 0, 'products_cents' => 0, 'delivery_cents' => 0, 'discount_cents' => 0, 'commission_cents' => 0];
        $prep = $ride = $late = [];
        $by = ['hour' => array_fill(0, 24, 0), 'kind' => [], 'method' => [], 'area' => [], 'reason' => []];
        $users = [];
        $q = DB::table('dl_orders')->when($store, fn ($x) => $x->where('store_id', $store->id))->whereNotNull('received_at')->whereBetween('received_at', [$from, $to]);
        $cols = ['id', 'user_id', 'status', 'kind', 'pay_method', 'neighborhood', 'subtotal_cents', 'delivery_cents', 'discount_store_cents', 'discount_platform_cents', 'total_cents', 'commission_cents', 'received_at', 'accepted_at', 'ready_at', 'delivered_at', 'expected_at', 'closed_by'];
        foreach ($q->select($cols)->orderBy('id')->cursor() as $o) {
            $at = Carbon::parse($o->received_at, 'UTC')->tz($tz);
            $k = $at->format($year ? 'Y-m' : 'Y-m-d');
            $z['orders']++;
            isset($series[$k]) && $series[$k]['orders']++;
            $by['hour'][$at->hour]++;
            $by['kind'][$o->kind] = ($by['kind'][$o->kind] ?? 0) + 1;
            $o->user_id && $users[$o->user_id] = true;
            if ($o->status === 'delivered') {
                $z['delivered']++;
                $z['sales_cents'] += $o->total_cents;
                $z['products_cents'] += $o->subtotal_cents;
                $z['delivery_cents'] += $o->delivery_cents;
                $z['discount_cents'] += $o->discount_store_cents + $o->discount_platform_cents;
                $z['commission_cents'] += $o->commission_cents;
                isset($series[$k]) && $series[$k]['sales_cents'] += $o->total_cents;
                $by['method'][$o->pay_method] = ($by['method'][$o->pay_method] ?? 0) + $o->total_cents;
                $o->neighborhood && $by['area'][$o->neighborhood] = ($by['area'][$o->neighborhood] ?? 0) + 1;
                $o->accepted_at && $o->ready_at && $prep[] = (strtotime($o->ready_at) - strtotime($o->accepted_at)) / 60;
                $o->received_at && $o->delivered_at && $ride[] = (strtotime($o->delivered_at) - strtotime($o->received_at)) / 60;
                $o->expected_at && $o->delivered_at && $late[] = strtotime($o->delivered_at) > strtotime($o->expected_at) ? 1 : 0;
            } elseif ($o->status === 'cancelled') {
                $z['cancelled']++;
                $by['reason'][$o->closed_by ?? 'system'] = ($by['reason'][$o->closed_by ?? 'system'] ?? 0) + 1;
            } elseif (in_array($o->status, ['refunded', 'refund_requested'], true)) {
                $z['refunded']++;
            } else {
                $z['open']++;
            }
        }
        arsort($by['area']);
        $avg = fn (array $a) => $a ? (int) round(array_sum($a) / count($a)) : null;
        $returning = $users ? DB::table('dl_orders')->when($store, fn ($x) => $x->where('store_id', $store->id))->where('status', 'delivered')->where('received_at', '<', $from)->whereIn('user_id', array_slice(array_keys($users), 0, 5000))->distinct()->count('user_id') : 0;
        $m = DB::table('dl_metrics')->when($store, fn ($x) => $x->where('store_id', $store->id))->where('day', '>=', $from->copy()->tz($tz)->format('Y-m-d'))->selectRaw('COALESCE(SUM(views), 0) AS views, COALESCE(SUM(carts), 0) AS carts, COALESCE(SUM(whatsapp), 0) AS whatsapp')->first();

        return ['period' => $period, 'totals' => $z + ['ticket_cents' => $z['delivered'] ? intdiv($z['sales_cents'], $z['delivered']) : 0, 'cancel_bp' => $z['orders'] ? intdiv($z['cancelled'] * 10000, $z['orders']) : 0],
            'series' => array_values($series), 'by_hour' => $by['hour'], 'by_kind' => (object) $by['kind'], 'by_method' => array_map(fn ($k, $v) => ['label' => DlCatalog::PAY_METHODS[$k], 'cents' => $v], array_keys($by['method']), $by['method']),
            'by_area' => array_map(fn ($k, $v) => ['name' => $k, 'count' => $v], array_keys(array_slice($by['area'], 0, 10, true)), array_slice($by['area'], 0, 10, true)), 'cancelled_by' => (object) $by['reason'], 'products' => $this->products($store, $from, $to),
            'customers' => ['total' => count($users), 'returning' => $returning, 'new' => count($users) - $returning], 'times' => ['prep_min' => $avg($prep), 'total_min' => $avg($ride), 'late_bp' => $late ? intdiv(array_sum($late) * 10000, count($late)) : null],
            'visits' => ['views' => (int) $m->views, 'carts' => (int) $m->carts, 'whatsapp' => (int) $m->whatsapp, 'conversion_bp' => $m->views ? min(10000, intdiv($z['orders'] * 10000, (int) $m->views)) : null]];
    }

    private function products(?Store $s, Carbon $from, Carbon $to, int $limit = 10): array
    {
        return DB::table('dl_order_items AS i')->join('dl_orders AS o', 'o.id', '=', 'i.order_id')->when($s, fn ($x) => $x->where('o.store_id', $s->id))->where('o.status', 'delivered')->whereBetween('o.received_at', [$from, $to])
            ->groupBy('i.product_id', 'i.name')->selectRaw('i.product_id, i.name, SUM(i.qty) AS qty, SUM(i.total_cents) AS cents')->orderByRaw('SUM(i.qty) DESC')->orderBy('i.name')->limit($limit)->get()->map(fn ($r) => ['name' => $r->name, 'qty' => (int) $r->qty, 'cents' => (int) $r->cents])->all();
    }

    /** Agora: o que o painel mostra no topo. */
    public function now(Store $s): array
    {
        $n = DB::table('dl_orders')->where('store_id', $s->id)->whereIn('status', OrderFlow::OPEN)->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status')->map(fn ($n) => (int) $n);

        return ['by_status' => $n, 'open' => $n->sum(), 'refunds' => DB::table('dl_orders')->where('store_id', $s->id)->where('status', 'refund_requested')->count(), 'tickets' => DB::table('dl_tickets')->where('store_id', $s->id)->where('status', 'open')->count(),
            'low_stock' => DB::table('dl_products')->where('store_id', $s->id)->whereNull('deleted_at')->where('active', true)->where('track_stock', true)->where('stock', '<=', 5)->count(), 'unanswered_reviews' => DB::table('dl_reviews')->where('store_id', $s->id)->where('status', 'visible')->whereNull('reply')->count()];
    }

    /** Linhas para a planilha CSV. Sem telefone nem endereço do cliente. */
    public function csv(?Store $s, string $what, string $period): string
    {
        $tz = $s?->timezone ?? 'America/Sao_Paulo';
        [$from, $to] = self::range($period, $tz);
        $brl = fn (?int $c) => number_format((int) $c / 100, 2, ',', '');
        $dt = fn ($d) => $d ? $d->copy()->tz($tz)->format('d/m/Y H:i') : '';
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\xEF\xBB\xBF");
        // Célula que começa com = + - @ não pode virar fórmula na planilha
        $put = fn (array $row) => fputcsv($out, array_map(fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && ! preg_match('/^-?\d+(,\d+)?$/', $v) ? "'{$v}" : $v, $row), ';', '"', '');
        $name = $s ? [] : ['Loja'];
        if ($what === 'products') {
            $put(['Produto', 'Quantidade', 'Valor vendido']);
            foreach ($this->products($s, $from, $to, 5000) as $p) {
                $put([$p['name'], $p['qty'], $brl($p['cents'])]);
            }
        } elseif ($what === 'payments') {
            $put([...$name, 'Pedido', 'Data', 'Situação', 'Valor', 'Meio', 'Comissão no split', 'Número no Mercado Pago', 'Aprovado em', 'Devolvido em']);
            Payment::with(['order:id,code', 'store:id,name'])->when($s, fn ($q) => $q->where('store_id', $s->id))->whereBetween('created_at', [$from, $to])->orderBy('id')->chunk(500, fn ($rows) => $rows->each(fn ($p) => $put([...($s ? [] : [$p->store?->name]), $p->order?->code, $dt($p->created_at), DlCatalog::PAYMENT_STATUS[$p->status], $brl($p->amount_cents), $p->mp_method, $brl($p->fee_cents), $p->mp_payment_id, $dt($p->approved_at), $dt($p->refunded_at)])));
        } else {
            $put([...$name, 'Pedido', 'Data', 'Situação', 'Tipo', 'Bairro', 'Produtos', 'Entrega', 'Desconto da loja', 'Desconto da plataforma', 'Total', 'Pagamento', 'Situação do pagamento', 'Comissão', 'Concluído em', 'Motivo do cancelamento']);
            Order::with('store:id,name')->when($s, fn ($q) => $q->where('store_id', $s->id))->whereNotNull('received_at')->whereBetween('received_at', [$from, $to])->orderBy('id')->chunk(500, fn ($rows) => $rows->each(fn ($o) => $put([...($s ? [] : [$o->store?->name]), $o->code, $dt($o->received_at), OrderFlow::LABELS[$o->status], $o->kind === 'pickup' ? 'Retirada' : 'Entrega',
                $o->neighborhood, $brl($o->subtotal_cents), $brl($o->delivery_cents), $brl($o->discount_store_cents), $brl($o->discount_platform_cents), $brl($o->total_cents), DlCatalog::PAY_METHODS[$o->pay_method], DlCatalog::PAY_STATUS[$o->pay_status], $brl($o->commission_cents), $dt($o->delivered_at), $o->close_reason])));
        }
        rewind($out);

        return (string) stream_get_contents($out);
    }
}
