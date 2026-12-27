<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Botecos\Engine\Hours;
use App\Domains\Delivery\Engine\Commission;
use App\Domains\Delivery\Engine\Discounts;
use App\Domains\Delivery\Engine\DlError;
use App\Domains\Delivery\Engine\Freight;
use App\Domains\Delivery\Engine\Pricing;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\CommissionRule;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\LoyaltyEntry;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Zone;
use App\Domains\Delivery\Payments\DlMercadoPago;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Carbon;

/**
 * Conta da sacola. A mesma função serve para mostrar o total e para criar o pedido: preço, taxa e desconto sempre saem
 * daqui, nunca do navegador.
 */
class QuoteService
{
    public function __construct(private readonly DlMercadoPago $mp) {}

    private static function fail(DlError $e): never
    {
        throw new TrackingException($e->key, $e->getMessage(), 422);
    }

    /**
     * Itens com preço do servidor.
     *
     * @param  list<array{product_id:int, qty:int, options?:array<int,int>, note?:?string}>  $items
     * @return list<array>
     */
    public function lines(Store $s, array $items, bool $lock = false): array
    {
        $ids = array_values(array_unique(array_column($items, 'product_id')));
        $products = Product::with(['groups.options' => fn ($q) => $q->where('active', true)])->where('store_id', $s->id)->whereIn('id', $ids)->orderBy('id')->when($lock, fn ($q) => $q->lockForUpdate())->get()->keyBy('id');
        $out = [];
        $wanted = [];
        foreach ($items as $i) {
            $p = $products[$i['product_id']] ?? throw new TrackingException('product_gone', 'Um produto da sacola saiu do cardápio. Tire e escolha outro.', 422);
            if (! $p->available()) {
                throw new TrackingException('product_unavailable', "“{$p->name}” acabou. Tire da sacola para continuar.", 422);
            }
            $qty = (int) $i['qty'];
            $wanted[$p->id] = ($wanted[$p->id] ?? 0) + $qty;
            if ($p->max_qty && $wanted[$p->id] > $p->max_qty) {
                throw new TrackingException('qty_limit', "Cada pedido pode levar até {$p->max_qty} de “{$p->name}”.", 422);
            }
            if ($p->track_stock && $wanted[$p->id] > $p->stock) {
                throw new TrackingException('stock', "Só restam {$p->stock} de “{$p->name}”.", 422);
            }
            try {
                $u = Pricing::unit(['price' => $p->promo() ?? $p->price_cents, 'groups' => $p->groups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'min' => $g->min, 'max' => $g->max, 'pricing' => $g->pricing,
                    'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'price' => $o->price_cents, 'max_qty' => $o->max_qty])->all()])->all()], array_map(intval(...), $i['options'] ?? []));
            } catch (DlError $e) {
                throw new TrackingException($e->key, "{$p->name}: {$e->getMessage()}", 422);
            }
            $out[] = ['product_id' => $p->id, 'name' => $p->name, 'sku' => $p->sku, 'qty' => $qty, 'list_cents' => $p->price_cents, 'unit_cents' => $u['unit'], 'total_cents' => $u['unit'] * $qty, 'options' => $u['options'],
                'note' => $p->allow_note ? DlCatalog::clean($i['note'] ?? null, 200) : null, 'adults_only' => $p->adults_only, 'photo' => DlView::img($p->photo_path)];
        }

        return $out;
    }

    /**
     * Taxa de entrega e distância até um ponto; null na taxa quando não atende, com o motivo.
     *
     * @param  array{lat:float, lng:float, municipality_id?:?int, neighborhood?:?string}  $to
     * @return array{fee:?int, distance_m:int, minutes:int, error:?string, error_code:?string}
     */
    public function freight(Store $s, array $to, int $itemsCents, ?City $city = null): array
    {
        if ($s->lat === null || ! $s->delivers || ! $s->freight) {
            return ['fee' => null, 'distance_m' => 0, 'minutes' => 0, 'error' => 'Esta loja só atende retirada.', 'error_code' => 'no_delivery'];
        }
        $m = Freight::road(Geo::distanceMeters($s->lat, $s->lng, $to['lat'], $to['lng']));
        $zone = null;
        if (! empty($to['neighborhood']) && ! empty($to['municipality_id'])) {
            $key = DlCatalog::key($to['neighborhood']);
            $z = $s->relationLoaded('zones') ? $s->zones->first(fn ($x) => $x->municipality_id === (int) $to['municipality_id'] && $x->neighborhood_key === $key) : Zone::where('store_id', $s->id)->where('municipality_id', $to['municipality_id'])->where('neighborhood_key', $key)->first();
            $zone = $z ? ['fee_cents' => $z->fee_cents, 'blocked' => $z->blocked] : null;
        }
        $city ??= City::where('municipality_id', $s->municipality_id)->first();
        try {
            $fee = Freight::fee($s->freight, $m, $zone, $itemsCents, Carbon::now($s->timezone)->format('H:i'), $city?->fee_limits ?? []);
        } catch (DlError $e) {
            return ['fee' => null, 'distance_m' => $m, 'minutes' => Freight::minutes($m), 'error' => $e->getMessage(), 'error_code' => $e->key];
        }

        return ['fee' => $fee, 'distance_m' => $m, 'minutes' => Freight::minutes($m), 'error' => null, 'error_code' => null];
    }

    /** Promoções automáticas valendo agora. */
    public static function promotions(Store $s): array
    {
        $n = Carbon::now($s->timezone);
        $today = strtolower($n->format('D'));
        $yesterday = Hours::DAYS[(array_search($today, Hours::DAYS, true) + 6) % 7];
        $rows = $s->relationLoaded('promotions') ? $s->promotions : $s->promotions()->get();

        return $rows->filter(fn ($p) => $p->active && (! $p->starts_at || $p->starts_at->isPast()) && (! $p->ends_at || $p->ends_at->isFuture()) && Discounts::runsNow($p->days, $p->from_time, $p->to_time, $today, $yesterday, $n->format('H:i')))
            ->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'kind' => $p->kind, 'value' => $p->value, 'min' => $p->min_cents, 'product_ids' => $p->product_ids ?: null])->values()->all();
    }

    /** Cupom válido para esta pessoa e loja. Na criação do pedido a linha vem travada, para o limite não estourar. */
    public function coupon(Store $s, ?User $u, string $code, bool $lock = false): Coupon
    {
        $code = mb_strtoupper(trim($code));
        // O cupom da loja vence o da plataforma quando os dois têm o mesmo código
        $c = Coupon::where('code', $code)->where('active', true)->where(fn ($q) => $q->whereNull('store_id')->orWhere('store_id', $s->id))->orderByRaw('CASE WHEN store_id IS NULL THEN 1 ELSE 0 END')->when($lock, fn ($q) => $q->lockForUpdate())->first();
        $bad = fn (string $m, string $k = 'coupon_invalid') => throw new TrackingException($k, $m, 422);
        $c || $bad('Cupom não encontrado nesta loja.');
        ($c->starts_at && $c->starts_at->isFuture()) && $bad('Este cupom ainda não começou a valer.');
        ($c->ends_at && $c->ends_at->isPast()) && $bad('Este cupom venceu.');
        ($c->user_id && $c->user_id !== $u?->id) && $bad('Este cupom é de outra conta.');
        ($c->total_limit !== null && $c->used >= $c->total_limit) && $bad('Este cupom esgotou.');
        ($c->category_id && ! $s->categories()->whereKey($c->category_id)->exists()) && $bad('Este cupom não vale para esta categoria de loja.');
        if ($u) {
            $used = $c->uses()->where('user_id', $u->id)->count();
            $used >= $c->per_user && $bad('Você já usou este cupom.');
            if ($c->first_order && Order::where('user_id', $u->id)->when($c->store_id, fn ($q) => $q->where('store_id', $c->store_id))->whereNotIn('status', ['cancelled', 'refunded'])->exists()) {
                $bad($c->store_id ? 'Este cupom é só para a primeira compra na loja.' : 'Este cupom é só para a primeira compra no Delivery Food.');
            }
        }

        return $c;
    }

    public static function points(Store $s, ?User $u): int
    {
        return $u ? (int) LoyaltyEntry::where('store_id', $s->id)->where('user_id', $u->id)->sum('points') : 0;
    }

    /** Formas de pagamento que funcionam de verdade nesta loja, agora. */
    public function methods(Store $s): array
    {
        $out = $this->mp->available($s) ? ['online'] : [];

        return [...$out, ...array_values(array_intersect(['pix', 'card', 'cash'], $s->door_payments ?? []))];
    }

    /**
     * @param  array{kind:string, items:array, coupon?:?string, use_points?:bool, point?:?array}  $d
     */
    public function quote(Store $s, ?User $u, array $d, bool $lock = false): array
    {
        $lines = $this->lines($s, $d['items'], $lock);
        $subtotal = array_sum(array_column($lines, 'total_cents'));
        $ship = ['fee' => 0, 'distance_m' => null, 'minutes' => 0, 'error' => null, 'error_code' => null];
        if ($d['kind'] === 'delivery') {
            $ship = ! empty($d['point']) ? $this->freight($s, $d['point'], $subtotal) : ['fee' => null, 'distance_m' => null, 'minutes' => 0, 'error' => 'Escolha o endereço para calcular a entrega.', 'error_code' => 'no_address'];
        } elseif (! $s->pickup) {
            throw new TrackingException('no_pickup', 'Esta loja não atende retirada.', 422);
        }
        $coupon = null;
        $couponError = null;
        if (! empty($d['coupon'])) {
            try {
                $coupon = $this->coupon($s, $u, $d['coupon'], $lock);
            } catch (TrackingException $e) {
                if ($lock) {
                    throw $e;
                }
                $couponError = $e->getMessage();
            }
        }
        $balance = self::points($s, $u);
        $l = $s->loyalty;
        $reward = ! empty($l['enabled']) && ! empty($d['use_points']) && $balance >= $l['reward_points'] ? ['points' => $l['reward_points'], 'cents' => $l['reward_cents']] : null;
        $items = array_map(fn ($x) => ['product_id' => $x['product_id'], 'total' => $x['total_cents']], $lines);
        $shape = fn (?Coupon $c) => $c ? ['id' => $c->id, 'code' => $c->code, 'kind' => $c->kind, 'value' => $c->value, 'max' => $c->max_discount_cents, 'min' => $c->min_cents, 'stackable' => $c->stackable, 'platform_share_bp' => $c->platform_share_bp] : null;
        try {
            $off = Discounts::apply($items, (int) $ship['fee'], self::promotions($s), $shape($coupon), $reward);
        } catch (DlError $e) {
            if ($lock) {
                self::fail($e);
            }
            $couponError = $e->getMessage();
            $coupon = null;
            $off = Discounts::apply($items, (int) $ship['fee'], self::promotions($s), null, $reward);
        }
        // Cupom que perdeu para a promoção não é gasto
        if ($coupon && ! in_array('coupon', array_column($off['lines'], 'type'), true)) {
            $coupon = null;
        }
        $total = $subtotal + (int) $ship['fee'] - $off['store'] - $off['platform'];
        $rule = $this->commissionRule($s);
        $onItems = array_sum(array_map(fn ($x) => $x['on'] === 'items' ? $x['store_cents'] : 0, $off['lines']));
        $base = Commission::base($subtotal, $onItems);

        return ['lines' => $lines, 'subtotal_cents' => $subtotal, 'delivery' => $ship, 'discounts' => $off['lines'], 'notes' => $off['dropped'], 'discount_store_cents' => $off['store'], 'discount_platform_cents' => $off['platform'], 'total_cents' => $total,
            'min_order_cents' => $s->min_order_cents, 'missing_cents' => max(0, $s->min_order_cents - $subtotal), 'coupon' => $coupon, 'coupon_error' => $couponError, 'points_used' => $off['points'], 'points_balance' => $balance,
            'commission' => ['rule' => $rule ? array_intersect_key($rule, array_flip(['id', 'scope', 'name', 'percent_bp', 'fixed_cents'])) : null, 'base_cents' => $base, 'amount_cents' => Commission::amount($rule, $base)],
            'eta' => ['min' => $s->prep_min + $ship['minutes'], 'max' => $s->prep_max + $ship['minutes']], 'adults_only' => in_array(true, array_column($lines, 'adults_only'), true)];
    }

    public function commissionRule(Store $s): ?array
    {
        $cats = $s->categories->pluck('id')->all();
        $rows = CommissionRule::where('active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->where('scope', 'global')->orWhere(fn ($w) => $w->where('scope', 'store')->where('scope_id', $s->id))->orWhere(fn ($w) => $w->where('scope', 'category')->whereIn('scope_id', $cats))
                ->when($s->plan_id, fn ($w, $p) => $w->orWhere(fn ($x) => $x->where('scope', 'plan')->where('scope_id', $p))))->get();

        return Commission::pick($rows->map(fn ($r) => $r->only(['id', 'scope', 'name', 'percent_bp', 'fixed_cents', 'promo']))->all());
    }
}
