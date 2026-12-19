<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Barbearia\Engine\BbError;
use App\Domains\Barbearia\Engine\Commission;
use App\Domains\Barbearia\Engine\Coupon as CouponRule;
use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\CashClosing;
use App\Domains\Barbearia\Models\Coupon;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\QueueEntry;
use App\Domains\Barbearia\Models\Sale;
use App\Domains\Barbearia\Models\SaleItem;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\ShopProduct;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Caixa da barbearia: venda de serviços e produtos (com barbeiro em cada item), forma de pagamento, desconto/cupom,
 * comissão calculada pelo motor (Commission), cancelamento auditado, fechamento do dia e relatório de comissões.
 * Registro gerencial: não é documento fiscal.
 */
class CashService
{
    public function __construct(private readonly AuditLogger $audit) {}

    private function tz(): string
    {
        return (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
    }

    /**
     * $d: items[{kind, service_id?|product_id?, name?, unit_cents?, qty?, member_id?}], method, discount_cents?, coupon?,
     *     appointment_id?, queue_entry_id?, customer_name?
     */
    public function sell(Member $actor, Shop $shop, array $d): Sale
    {
        if (! array_key_exists($d['method'] ?? '', Sale::METHODS) || ($d['method'] === 'online')) {
            throw new TrackingException('invalid_method', 'Forma de pagamento inválida.', 422);
        }
        $items = (array) ($d['items'] ?? []);
        if (! $items || count($items) > 20) {
            throw new TrackingException('invalid_items', 'A venda precisa de 1 a 20 itens.', 422);
        }
        $members = Member::where('shop_id', $shop->id)->where('status', 'active')->get()->keyBy('id');
        $lines = [];
        foreach ($items as $it) {
            $kind = ($it['kind'] ?? '') === 'product' ? 'product' : 'service';
            $memberId = isset($it['member_id']) ? (int) $it['member_id'] : null;
            if ($memberId && ! $members->has($memberId)) {
                throw new TrackingException('invalid_member', 'Barbeiro inválido em um item.', 422);
            }
            if (! ShopAccess::can($actor, 'cash.manage') && $actor->role === 'barber' && $memberId && $memberId !== $actor->id) {
                throw new TrackingException('forbidden', 'Você só lança itens no seu nome.', 403);
            }
            $qty = max(1, min(50, (int) ($it['qty'] ?? 1)));
            if ($kind === 'service') {
                $s = ! empty($it['service_id']) ? Service::where('shop_id', $shop->id)->find($it['service_id']) : null;
                $name = $s?->name ?? BbCatalog::clean($it['name'] ?? null, 80);
                $unit = isset($it['unit_cents']) ? max(0, (int) $it['unit_cents']) : (int) ($s?->price_cents ?? -1);
                $bp = $memberId ? ($s?->commission_bp ?? $members[$memberId]->service_bp) : 0;
            } else {
                $p = ! empty($it['product_id']) ? ShopProduct::where('shop_id', $shop->id)->find($it['product_id']) : null;
                $name = $p?->name ?? BbCatalog::clean($it['name'] ?? null, 80);
                $unit = isset($it['unit_cents']) ? max(0, (int) $it['unit_cents']) : (int) ($p?->price_cents ?? -1);
                $bp = $memberId ? $members[$memberId]->product_bp : 0;
            }
            if (! $name || $unit < 0) {
                throw new TrackingException('invalid_item', 'Item sem nome ou sem preço.', 422);
            }
            $lines[] = ['kind' => $kind, 'service_id' => $s->id ?? null, 'product_id' => $p->id ?? null, 'member_id' => $memberId, 'name' => $name,
                'qty' => $qty, 'unit_cents' => $unit, 'total_cents' => $unit * $qty, 'bp' => (int) $bp];
            unset($s, $p);
        }
        $subtotal = array_sum(array_column($lines, 'total_cents'));
        $discount = max(0, (int) ($d['discount_cents'] ?? 0));
        if ($discount > 0 && ! ShopAccess::can($actor, 'cash.manage') && $discount > intdiv($subtotal * (int) config('onibus.barbearia.staff_max_discount_bp', 1000), 10000)) {
            throw new TrackingException('discount_limit', 'Desconto acima do permitido para o seu papel. Peça ao gerente.', 403);
        }
        $coupon = null;
        if (! empty($d['coupon'])) {
            $coupon = Coupon::where('shop_id', $shop->id)->where('code', CouponRule::normalizeCode((string) $d['coupon']))->first()
                ?? throw new TrackingException('invalid_coupon', 'Cupom não encontrado.', 422);
            $r = CouponRule::apply(['active' => $coupon->active, 'kind' => $coupon->kind, 'value' => $coupon->value, 'min_cents' => $coupon->min_cents,
                'max_uses' => $coupon->max_uses, 'per_user' => 1000, 'starts_at' => $coupon->starts_at?->timestamp, 'ends_at' => $coupon->ends_at?->timestamp],
                $subtotal, now()->timestamp, 0, DB::table('bb_coupon_uses')->where('coupon_id', $coupon->id)->count());
            if (! $r['ok']) {
                throw new TrackingException('invalid_coupon', $r['reason'], 422);
            }
            $discount += $r['cents'];
        }
        $ap = ! empty($d['appointment_id']) ? Appointment::where('shop_id', $shop->id)->find($d['appointment_id']) : null;
        $prepaid = $ap ? $ap->paid_cents : 0;
        if ($ap && Sale::where('appointment_id', $ap->id)->whereNull('cancelled_at')->exists()) {
            throw new TrackingException('already_sold', 'Este atendimento já foi lançado no caixa.', 409);
        }
        if ($ap && $ap->coupon_id && $ap->discount_cents > 0) {   // desconto do agendamento já vem junto
            $discount += $ap->discount_cents;
        }
        $discount = min($discount, $subtotal);
        try {
            $split = Commission::split($lines, $discount);
        } catch (BbError $e) {
            throw new TrackingException($e->key, $e->getMessage(), 422);
        }
        $queue = ! empty($d['queue_entry_id']) ? QueueEntry::where('shop_id', $shop->id)->find($d['queue_entry_id']) : null;

        return DB::transaction(function () use ($actor, $shop, $d, $split, $subtotal, $discount, $prepaid, $ap, $queue, $coupon) {
            $sale = Sale::create(['shop_id' => $shop->id, 'appointment_id' => $ap?->id, 'queue_entry_id' => $queue?->id,
                'customer_user_id' => $ap?->customer_user_id ?? $queue?->customer_user_id,
                'customer_name' => BbCatalog::clean($d['customer_name'] ?? null, 80) ?? $ap?->customer_name ?? $queue?->customer_name,
                'created_by' => $actor->user_id, 'method' => $d['method'], 'subtotal_cents' => $subtotal, 'discount_cents' => $discount,
                'total_cents' => $subtotal - $discount, 'prepaid_cents' => min($prepaid, $subtotal - $discount), 'coupon_id' => $coupon?->id]);
            foreach ($split as $l) {
                SaleItem::create(['sale_id' => $sale->id, 'kind' => $l['kind'], 'service_id' => $l['service_id'], 'product_id' => $l['product_id'],
                    'member_id' => $l['member_id'], 'name' => $l['name'], 'qty' => $l['qty'], 'unit_cents' => $l['unit_cents'], 'total_cents' => $l['total_cents'],
                    'discount_cents' => $l['discount_cents'], 'net_cents' => $l['net_cents'], 'commission_bp' => $l['bp'], 'commission_cents' => $l['commission_cents']]);
                if ($l['product_id']) {
                    ShopProduct::whereKey($l['product_id'])->whereNotNull('stock')->decrement('stock', $l['qty']);
                }
            }
            if ($coupon) {
                DB::table('bb_coupon_uses')->insert(['coupon_id' => $coupon->id, 'user_id' => $sale->customer_user_id, 'sale_id' => $sale->id,
                    'discount_cents' => $discount, 'created_at' => now()]);
            }
            if ($ap && in_array($ap->status, ['confirmed', 'in_service'], true)) {
                $ap->update(['status' => 'done']);
            }
            if ($queue && in_array($queue->status, ['called', 'in_service'], true)) {
                $queue->update(['status' => 'done', 'finished_at' => now()]);
            }

            return $sale->load('items');
        });
    }

    public function cancel(Member $actor, Shop $shop, int $saleId, string $reason): Sale
    {
        $s = Sale::where('shop_id', $shop->id)->findOrFail($saleId);
        if ($s->cancelled_at) {
            throw new TrackingException('already_cancelled', 'Venda já cancelada.', 409);
        }
        if (CashClosing::where('shop_id', $shop->id)->where('day', $s->created_at->copy()->tz($this->tz())->format('Y-m-d'))->exists()) {
            throw new TrackingException('day_closed', 'O caixa deste dia já foi fechado.', 409);
        }
        $s->update(['cancelled_at' => now(), 'cancelled_by' => $actor->user_id, 'cancel_reason' => BbCatalog::clean($reason, 200)]);
        foreach ($s->items as $i) {
            if ($i->product_id) {
                ShopProduct::whereKey($i->product_id)->whereNotNull('stock')->increment('stock', $i->qty);
            }
        }
        DB::table('bb_coupon_uses')->where('sale_id', $s->id)->delete();
        $this->audit->log('barbearia.sale_cancelled', $s, ['reason' => $reason], $actor->user_id);

        return $s;
    }

    /** Resumo do dia: vendas válidas, totais por forma, dinheiro esperado e se já foi fechado. */
    public function day(Shop $shop, string $date): array
    {
        $tz = $this->tz();
        $d = Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay();
        $sales = Sale::with('items')->where('shop_id', $shop->id)->whereBetween('created_at', [$d->copy()->utc(), $d->copy()->addDay()->utc()])->orderBy('id')->get();
        $valid = $sales->whereNull('cancelled_at');
        $byMethod = [];
        foreach ($valid as $s) {
            $byMethod[$s->method] = ($byMethod[$s->method] ?? 0) + ($s->total_cents - $s->prepaid_cents);
        }
        $prepaid = (int) $valid->sum('prepaid_cents');
        if ($prepaid > 0) {
            $byMethod['online'] = ($byMethod['online'] ?? 0) + $prepaid;
        }

        return ['date' => $date, 'sales' => $sales, 'by_method' => $byMethod, 'total_cents' => (int) $valid->sum('total_cents'),
            'expected_cash_cents' => (int) ($byMethod['dinheiro'] ?? 0), 'count' => $valid->count(),
            'closing' => CashClosing::where('shop_id', $shop->id)->where('day', $date)->first()];
    }

    public function close(Member $actor, Shop $shop, string $date, int $countedCash, ?string $notes): CashClosing
    {
        if (CashClosing::where('shop_id', $shop->id)->where('day', $date)->exists()) {
            throw new TrackingException('already_closed', 'O caixa deste dia já foi fechado.', 409);
        }
        $sum = $this->day($shop, $date);
        $c = CashClosing::create(['shop_id' => $shop->id, 'day' => $date, 'totals' => $sum['by_method'], 'expected_cash_cents' => $sum['expected_cash_cents'],
            'counted_cash_cents' => max(0, $countedCash), 'difference_cents' => max(0, $countedCash) - $sum['expected_cash_cents'],
            'notes' => BbCatalog::clean($notes, 300), 'closed_by' => $actor->user_id]);
        $this->audit->log('barbearia.cash_closed', $c, ['difference_cents' => $c->difference_cents], $actor->user_id);

        return $c;
    }

    /** Comissões no período (vendas válidas), por barbeiro. Barbeiro sem cash.manage vê só a dele. */
    public function commissions(Member $actor, Shop $shop, string $from, string $to): array
    {
        $tz = $this->tz();
        $a = Carbon::createFromFormat('Y-m-d', $from, $tz)->startOfDay();
        $b = Carbon::createFromFormat('Y-m-d', $to, $tz)->endOfDay();
        if ($a->gt($b) || $a->diffInDays($b) > 92) {
            throw new TrackingException('invalid_period', 'Período inválido (até 3 meses).', 422);
        }
        $q = SaleItem::query()->join('bb_sales', 'bb_sales.id', '=', 'bb_sale_items.sale_id')->where('bb_sales.shop_id', $shop->id)
            ->whereNull('bb_sales.cancelled_at')->whereBetween('bb_sales.created_at', [$a->copy()->utc(), $b->copy()->utc()]);
        if (! ShopAccess::can($actor, 'cash.manage')) {
            $q->where('bb_sale_items.member_id', $actor->id);
        }
        $lines = $q->get(['bb_sale_items.kind', 'bb_sale_items.member_id', 'bb_sale_items.qty', 'bb_sale_items.net_cents', 'bb_sale_items.commission_cents'])->toArray();
        $names = Member::where('shop_id', $shop->id)->pluck('display_name', 'id');

        return array_map(fn ($r) => $r + ['name' => $names[$r['member_id']] ?? '—'], Commission::byMember($lines));
    }

    public static function saleView(Sale $s, string $tz): array
    {
        return ['id' => $s->id, 'code' => $s->code, 'at' => $s->created_at->copy()->tz($tz)->format('H:i'), 'method' => $s->method,
            'method_label' => Sale::METHODS[$s->method] ?? $s->method, 'customer' => $s->customer_name, 'subtotal_cents' => $s->subtotal_cents,
            'discount_cents' => $s->discount_cents, 'total_cents' => $s->total_cents, 'prepaid_cents' => $s->prepaid_cents,
            'cancelled' => (bool) $s->cancelled_at, 'cancel_reason' => $s->cancel_reason,
            'items' => $s->items->map(fn ($i) => ['kind' => $i->kind, 'name' => $i->name, 'qty' => $i->qty, 'total_cents' => $i->total_cents, 'net_cents' => $i->net_cents,
                'member_id' => $i->member_id, 'commission_cents' => $i->commission_cents])->values()];
    }
}
