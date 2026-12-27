<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Engine\Pricing;
use App\Domains\Delivery\Engine\Freight;
use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Identity\Models\User;

/** Formatos da API. O público nunca recebe dado do responsável, WhatsApp, cliente, comissão ou situação interna. */
final class DlView
{
    public const CARD_WITH = ['municipality:id,name,uf,slug', 'categories:id,slug,name,icon,regulated', 'mainCategory:id,slug,name,icon', 'zones', 'promotions'];

    public static function site(string $path = ''): string
    {
        return rtrim((string) config('onibus.delivery_frontend_url'), '/').$path;
    }

    public static function img(?string $path): ?string
    {
        return BtMedia::url($path);
    }

    public static function iso($d): ?string
    {
        return $d?->toIso8601String();
    }

    /** Centésimos → 4.6; sem avaliação, null. */
    public static function stars(?int $x): ?float
    {
        return $x === null ? null : round($x / 100, 1);
    }

    /** Primeiro nome e inicial: quem avalia não tem o nome completo exposto. */
    public static function shortName(?string $name): string
    {
        $p = preg_split('/\s+/', trim((string) $name)) ?: [];

        return ($p[0] ?? '') !== '' ? $p[0].(count($p) > 1 ? ' '.mb_substr(end($p), 0, 1).'.' : '') : 'Cliente';
    }

    public static function address(Store $s): string
    {
        $street = implode(', ', array_filter([$s->address, $s->address_number, $s->complement]));

        return implode(' - ', array_filter([$street, $s->neighborhood, $s->municipality ? "{$s->municipality->name}/{$s->municipality->uf}" : null]));
    }

    // ------------------------------------------------------------------ loja

    /** @param array{open?:array, freight?:?array, km?:?float, promos?:array, min_fee?:?int} $x contas já feitas pelo MarketService */
    public static function card(Store $s, array $x = []): array
    {
        $cat = fn ($c) => $c ? ['slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon] : null;
        $open = $x['open'] ?? StoreService::openNow($s);
        $f = $x['freight'] ?? null;
        $ride = $f['minutes'] ?? 0;
        $promos = $x['promos'] ?? QuoteService::promotions($s);

        return ['id' => $s->id, 'slug' => $s->slug, 'name' => $s->name, 'logo' => self::img($s->logo_path), 'cover' => $s->cover_path ? BtMedia::sized($s->cover_path, $s->cover_widths ?? [], 640) : null, 'category' => $cat($s->mainCategory), 'categories' => $s->categories->map($cat)->values(),
            'neighborhood' => $s->neighborhood, 'city' => $s->municipality?->name, 'uf' => $s->municipality?->uf, 'city_slug' => $s->municipality?->slug, 'lat' => $s->lat, 'lng' => $s->lng, 'open' => $open, 'rating' => self::stars($s->rating_avg), 'reviews' => $s->rating_count,
            'delivers' => $s->delivers, 'pickup' => $s->pickup, 'eta' => ['min' => $s->prep_min + $ride, 'max' => $s->prep_max + $ride, 'with_ride' => $f !== null && $f['fee'] !== null], 'min_order_cents' => $s->min_order_cents, 'free_over_cents' => $s->delivers ? ($s->freight['free_over_cents'] ?? null) : null,
            'fee_cents' => $f['fee'] ?? null, 'fee_error' => $f['error'] ?? null, 'km' => isset($f['distance_m']) && $f['distance_m'] ? round($f['distance_m'] / 1000, 1) : (isset($x['km']) ? round($x['km'], 1) : null),
            'promos' => array_values(array_map(fn ($p) => self::promoLabel($p), $promos)), 'sponsored' => $s->isFeatured()];
    }

    public static function promoLabel(array $p): string
    {
        $what = match ($p['kind']) {
            'percent' => rtrim(rtrim(number_format($p['value'] / 100, 2, ',', ''), '0'), ',').'% off',
            'fixed' => DlCatalog::brl($p['value']).' off',
            default => 'Entrega grátis',
        };

        return $what.(! empty($p['product_ids']) ? ' em produtos escolhidos' : '').(! empty($p['min']) ? ' a partir de '.DlCatalog::brl($p['min']) : '');
    }

    public static function product(Product $p): array
    {
        $groups = $p->groups->map(fn ($g) => $g->only('id', 'name', 'kind', 'min', 'max', 'pricing') + ['options' => $g->options->where('active', true)->map->only('id', 'name', 'price_cents', 'max_qty')->values()])->filter(fn ($g) => count($g['options']) > 0)->values();
        $from = Pricing::from($groups);

        return ['id' => $p->id, 'name' => $p->name, 'description' => $p->description, 'kind' => $p->kind, 'section_id' => $p->section_id, 'price_cents' => $p->price_cents, 'promo_cents' => $p->promo(), 'photo' => self::img($p->photo_path), 'available' => $p->available(),
            'max_qty' => $p->track_stock ? min($p->max_qty ?? 99, max(0, $p->stock)) : $p->max_qty, 'allow_note' => $p->allow_note, 'adults_only' => $p->adults_only, 'prep_min' => $p->prep_min, 'sold_count' => $p->sold_count,
            'extra_cents' => $from['extra'], 'price_varies' => $from['varies'], 'groups' => $groups];
    }

    public static function manageProduct(Product $p): array
    {
        return $p->only('id', 'section_id', 'kind', 'name', 'description', 'sku', 'price_cents', 'promo_cents', 'prep_min', 'max_qty', 'allow_note', 'adults_only', 'track_stock', 'stock', 'active', 'sold_out', 'hidden', 'sold_count') + ['promo_until' => self::iso($p->promo_until), 'photo' => self::img($p->photo_path), 'available' => $p->available(),
            'groups' => $p->groups->map(fn ($g) => $g->only('id', 'name', 'kind', 'min', 'max', 'pricing') + ['options' => $g->options->map->only('id', 'name', 'price_cents', 'max_qty', 'active')->values()])->values()];
    }

    /** Página pública da loja. */
    public static function full(Store $s, array $methods, array $extra = []): array
    {
        $products = $s->products()->listed()->with('groups.options')->get();
        $sections = $s->sections->where('active', true);
        $list = $sections->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'products' => $products->where('section_id', $x->id)->map(fn ($p) => self::product($p))->values()]);
        $rest = $products->whereNotIn('section_id', $sections->pluck('id')->all());
        // Produto de seção desligada fica fora; sem seção vai para "Outros"
        $rest = $rest->whereNull('section_id');
        $rest->isNotEmpty() && $list->push(['id' => 0, 'name' => $sections->isEmpty() ? 'Cardápio' : 'Outros', 'products' => $rest->map(fn ($p) => self::product($p))->values()]);

        return self::card($s, $extra) + ['about' => $s->about, 'phone' => $s->phone, 'has_whatsapp' => (bool) $s->whatsapp, 'address' => self::address($s), 'zip' => $s->zip, 'hours' => $s->hours, 'timezone' => $s->timezone, 'license_checked' => $s->license_verified_at !== null,
            'sections' => $list->filter(fn ($x) => count($x['products']) > 0)->values(), 'methods' => array_map(fn ($m) => ['key' => $m, 'label' => DlCatalog::PAY_METHODS[$m]], $methods), 'freight_label' => self::freightLabel($s),
            'loyalty' => ! empty($s->loyalty['enabled']) ? array_diff_key($s->loyalty, ['enabled' => 1]) : null, 'url' => self::site("/loja/{$s->slug}")];
    }

    private static function freightLabel(Store $s): ?string
    {
        if (! $s->delivers || ! $s->freight) {
            return null;
        }

        return match ($s->freight['mode']) {
            'zones' => 'Taxa conforme o bairro',
            'distance' => 'Taxa conforme a distância',
            default => $s->freight['base_cents'] ? 'Taxa única de '.DlCatalog::brl($s->freight['base_cents']) : 'Entrega grátis',
        }.', até '.str_replace('.', ',', (string) $s->freight['radius_km']).' km';
    }

    /** Painel: o que a loja preencheu, conforme o acesso da pessoa. */
    public static function manage(Store $s, array $missing, array $perms, bool $mpReady): array
    {
        $base = ['id' => $s->id, 'slug' => $s->slug, 'name' => $s->name, 'logo' => self::img($s->logo_path), 'cover' => $s->cover_path ? BtMedia::sized($s->cover_path, $s->cover_widths ?? [], 960) : null, 'perms' => $perms, 'status' => $s->status, 'status_label' => DlCatalog::STORE_STATUS[$s->status],
            'review_note' => $s->review_note, 'open' => StoreService::openNow($s), 'paused' => $s->isPaused(), 'paused_until' => self::iso($s->paused_until), 'timezone' => $s->timezone, 'url' => self::site("/loja/{$s->slug}"), 'delivers' => $s->delivers, 'pickup' => $s->pickup, 'delivery_mode' => $s->delivery_mode,
            'prep_min' => $s->prep_min, 'prep_max' => $s->prep_max, 'auto_accept' => $s->auto_accept, 'rating' => self::stars($s->rating_avg), 'reviews' => $s->rating_count];
        if (! in_array('profile', $perms, true)) {
            return $base;
        }

        return $base + ['missing' => $missing, 'legal_name' => $s->legal_name, 'responsible_name' => $s->responsible_name, 'document' => $s->document, 'email' => $s->email, 'phone' => $s->phone, 'whatsapp' => $s->whatsapp, 'about' => $s->about, 'address' => $s->address, 'address_number' => $s->address_number,
            'complement' => $s->complement, 'neighborhood' => $s->neighborhood, 'zip' => $s->zip, 'municipality_id' => $s->municipality_id, 'lat' => $s->lat, 'lng' => $s->lng, 'category_ids' => $s->categories->pluck('id'), 'main_category_id' => $s->main_category_id, 'hours' => $s->hours,
            'freight' => $s->freight, 'min_order_cents' => $s->min_order_cents, 'max_open_orders' => $s->max_open_orders, 'online_payment' => $s->online_payment, 'door_payments' => $s->door_payments ?? [], 'loyalty' => $s->loyalty, 'license_note' => $s->license_note, 'mp_ready' => $mpReady,
            'zones' => $s->zones->map->only('id', 'municipality_id', 'neighborhood', 'fee_cents', 'blocked')->values(), 'plan' => $s->plan?->only('id', 'name'), 'featured_until' => $s->isFeatured() ? self::iso($s->featured_until) : null];
    }

    public static function coupon(Coupon $c): array
    {
        $rule = match ($c->kind) {
            'percent' => rtrim(rtrim(number_format($c->value / 100, 2, ',', ''), '0'), ',').'% de desconto',
            'fixed' => DlCatalog::brl($c->value).' de desconto',
            default => 'Entrega grátis',
        };

        return $c->only('id', 'code', 'title', 'kind', 'value', 'min_cents', 'max_discount_cents', 'first_order', 'stackable') + ['rule' => $rule, 'ends_at' => self::iso($c->ends_at), 'store' => $c->store?->only('slug', 'name'), 'category' => $c->category?->name];
    }

    public static function manageCoupon(Coupon $c): array
    {
        return self::coupon($c) + $c->only('total_limit', 'per_user', 'used', 'platform_share_bp', 'listed', 'active', 'category_id', 'store_id') + ['starts_at' => self::iso($c->starts_at), 'personal' => $c->user_id !== null];
    }

    public static function review(Review $r, bool $panel = false): array
    {
        return ['id' => $r->id, 'author' => self::shortName($r->user?->name), 'score' => self::stars($r->score), 'scores' => $r->scores, 'comment' => $r->comment, 'reply' => $r->reply, 'replied_at' => self::iso($r->replied_at), 'created_at' => self::iso($r->created_at)] + ($panel ? ['hidden' => $r->status === 'hidden', 'order' => $r->order?->code, 'courier_score' => self::stars($r->courier_score)] : []);
    }

    // ------------------------------------------------------------------ pedido

    private static function order(Order $o): array
    {
        return ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'status_label' => $o->status === 'delivered' && $o->kind === 'pickup' ? 'Retirado' : OrderFlow::LABELS[$o->status], 'kind' => $o->kind, 'pay_method' => $o->pay_method, 'pay_method_label' => DlCatalog::PAY_METHODS[$o->pay_method], 'pay_status' => $o->pay_status,
            'pay_status_label' => DlCatalog::PAY_STATUS[$o->pay_status], 'total_cents' => $o->total_cents, 'created_at' => self::iso($o->created_at), 'expected_at' => self::iso($o->expected_at), 'delivered_at' => self::iso($o->delivered_at)];
    }

    private static function items(Order $o): array
    {
        return $o->items->map(fn ($i) => $i->only('product_id', 'name', 'qty', 'list_cents', 'unit_cents', 'total_cents', 'options', 'note'))->all();
    }

    private static function money(Order $o): array
    {
        return ['subtotal_cents' => $o->subtotal_cents, 'delivery_cents' => $o->delivery_cents, 'discount_cents' => $o->discount_store_cents + $o->discount_platform_cents, 'discounts' => array_map(fn ($d) => ['label' => $d['label'], 'cents' => $d['cents']], $o->discounts ?? []), 'change_for_cents' => $o->change_for_cents];
    }

    /** Posição do entregador com horário e estado (regra 4); sem sinal recente, null. */
    public static function position(?Courier $c): ?array
    {
        if (! $c || ! $c->hasSignal()) {
            return null;
        }
        $age = (int) $c->seen_at->diffInSeconds(now(), true);

        return ['lat' => round((float) $c->lat, 5), 'lng' => round((float) $c->lng, 5), 'recorded_at' => self::iso($c->seen_at), 'state' => $age <= 45 ? 'live' : 'delayed'];
    }

    public static function customerRow(Order $o): array
    {
        return self::order($o) + ['store' => ['name' => $o->store->name, 'slug' => $o->store->slug, 'logo' => self::img($o->store->logo_path), 'live' => $o->store->status === 'approved' && ! $o->store->trashed()], 'items' => $o->items->map(fn ($i) => ['qty' => $i->qty, 'name' => $i->name])->all(), 'reviewed' => $o->review !== null];
    }

    /** Acompanhamento do cliente. Entregador: só o primeiro nome e o veículo, e a posição só com o pedido a caminho. */
    public static function customerOrder(Order $o): array
    {
        $d = $o->delivery;
        $done = $o->events->pluck('created_at', 'to_status');
        $online = $o->pay_method === 'online';
        $rank = array_column(OrderFlow::steps($o->kind, $online), 0);
        $at = array_search($o->status, $rank, true);
        $pay = $o->payments->last();
        $s = $o->store;

        return self::customerRow($o) + self::money($o) + ['items_full' => self::items($o), 'address' => $o->address ? array_intersect_key($o->address, array_flip(['label', 'street', 'number', 'complement', 'reference', 'neighborhood', 'city', 'uf', 'lat', 'lng'])) : null, 'note' => $o->note, 'close_reason' => $o->close_reason, 'closed_by' => $o->closed_by,
            'expires_at' => self::iso($o->expires_at), 'confirm_code' => in_array($o->status, ['delivered', 'cancelled', 'refunded', 'refund_requested', ...OrderFlow::UNPAID], true) ? null : $o->confirm_code,
            'steps' => array_map(fn ($x, $i) => ['key' => $x[0], 'label' => $x[1], 'done' => $at !== false ? $i <= $at : isset($done[$x[0]]), 'current' => $x[0] === $o->status, 'at' => self::iso($done[$x[0]] ?? null)], OrderFlow::steps($o->kind, $online), array_keys($rank)),
            'contact' => ['phone' => $s->phone, 'has_whatsapp' => (bool) $s->whatsapp, 'address' => self::address($s), 'lat' => $s->lat, 'lng' => $s->lng],
            'delivery' => $d ? ['mode' => $d->mode, 'mode_label' => DlCatalog::MODES[$d->mode], 'operator' => $d->operator, 'tracking_url' => $d->tracking_url, 'courier' => $d->courier ? ['name' => explode(' ', $d->courier->name)[0], 'vehicle' => DlCatalog::VEHICLES[$d->courier->vehicle], 'rating' => self::stars($d->courier->rating_avg)] : null,
                'position' => $o->status === 'on_the_way' ? self::position($d->courier) : null] : null,
            'payment' => $online && $pay ? ['status' => $pay->status, 'status_label' => DlCatalog::PAYMENT_STATUS[$pay->status]] : null, 'receiver' => $o->terms['store'] ?? $s->name,
            'can' => ['pay' => $online && in_array($o->status, OrderFlow::UNPAID, true) && $o->expires_at?->isFuture(), 'cancel' => OrderFlow::can(OrderService::context($o), $o->status, 'cancelled', 'customer'),
                'review' => $o->status === 'delivered' && ! $o->review && $o->delivered_at?->gt(now()->subDays(DlSettings::int('review_days'))),
                'refund' => $o->delivered_at?->gt(now()->subDays(DlSettings::int('refund_days'))) && OrderFlow::can(OrderService::context($o), $o->status, 'refund_requested', 'customer'), 'help' => ! in_array($o->status, OrderFlow::UNPAID, true)]];
    }

    /** Quadro da loja. Cozinha não recebe nome, telefone, endereço nem valores. */
    public static function storeOrder(Order $o, array $perms, bool $full = false): array
    {
        $front = in_array('orders', $perms, true);
        $ship = $front || in_array('dispatch', $perms, true);
        $d = $o->delivery;
        $ctx = OrderService::context($o);
        $can = fn (string $to) => OrderFlow::can($ctx, $o->status, $to, 'store');
        $out = ['id' => $o->id, 'code' => $o->code, 'status' => $o->status, 'status_label' => OrderFlow::LABELS[$o->status], 'kind' => $o->kind, 'created_at' => self::iso($o->received_at ?? $o->created_at), 'expected_at' => self::iso($o->expected_at), 'expires_at' => self::iso($o->expires_at), 'accepted_at' => self::iso($o->accepted_at), 'note' => $o->note,
            'items' => $o->items->map(fn ($i) => $i->only('name', 'qty', 'options', 'note'))->all(), 'can' => ['accept' => $front && $can('accepted'), 'prepare' => $can('preparing'), 'ready' => $can('ready_pickup') || $can('awaiting_courier'), 'cancel' => $front && $can('cancelled'),
                'send' => $ship && $can('on_the_way'), 'finish' => $ship && $can('delivered') && $o->status !== 'refund_requested', 'assign' => $ship && $o->kind === 'delivery' && in_array($o->status, ['preparing', 'awaiting_courier', 'courier_assigned'], true) && ! ($d?->mode === 'network' && $d->status === 'assigned'),
                'network' => $ship && $o->status === 'awaiting_courier' && $d?->status === 'waiting', 'refund' => in_array('payments', $perms, true) && ($can('refund_requested') || $o->status === 'refund_requested')]];
        if (! $ship) {
            return $out;
        }
        $out += ['customer' => $o->customer_name ?? 'Dados apagados', 'phone' => $o->customer_phone, 'address' => $o->address, 'neighborhood' => $o->neighborhood, 'distance_m' => $o->distance_m, 'pay_method' => $o->pay_method, 'pay_method_label' => DlCatalog::PAY_METHODS[$o->pay_method], 'pay_status' => $o->pay_status, 'pay_status_label' => DlCatalog::PAY_STATUS[$o->pay_status],
            'total_cents' => $o->total_cents, 'change_for_cents' => $o->change_for_cents, 'close_reason' => $o->close_reason, 'closed_by' => $o->closed_by,
            'delivery' => $d ? ['mode' => $d->mode, 'mode_label' => DlCatalog::MODES[$d->mode], 'status' => $d->status, 'pay_cents' => $d->pay_cents, 'operator' => $d->operator, 'tracking_url' => $d->tracking_url, 'courier' => $d->courier ? ['id' => $d->courier->id, 'name' => $d->courier->name, 'phone' => $d->status === 'done' ? null : $d->courier->phone, 'vehicle' => DlCatalog::VEHICLES[$d->courier->vehicle], 'plate' => $d->courier->plate] : null,
                'position' => $o->status === 'on_the_way' ? self::position($d->courier) : null] : null];

        return $full ? $out + self::money($o) + ['items_full' => self::items($o), 'history' => $o->events->map(fn ($e) => ['status' => OrderFlow::LABELS[$e->to_status], 'actor' => $e->actor, 'note' => $e->note, 'at' => self::iso($e->created_at)])->all()] : $out;
    }

    /** Para o entregador: endereço e telefone do cliente só com a entrega na mão dele; na oferta, só o bairro. */
    public static function courierJob(Delivery $d): array
    {
        $o = $d->order;
        $s = $o->store;
        $mine = in_array($d->status, ['assigned', 'picked'], true);
        $collect = $o->pay_status === 'on_delivery';

        return ['id' => $d->id, 'code' => $o->code, 'status' => $d->status, 'order_status' => $o->status, 'status_label' => OrderFlow::LABELS[$o->status], 'pay_cents' => $d->pay_cents, 'distance_m' => $o->distance_m, 'store' => ['name' => $s->name, 'address' => self::address($s), 'phone' => $mine ? $s->phone : null, 'lat' => $s->lat, 'lng' => $s->lng],
            'neighborhood' => $o->neighborhood, 'ready' => $o->ready_at !== null, 'done_at' => self::iso($d->done_at), 'paid_at' => self::iso($d->paid_at), 'pay_confirmed_at' => self::iso($d->pay_confirmed_at)]
            + ($mine ? ['customer' => self::shortName($o->customer_name), 'phone' => $o->customer_phone, 'address' => $o->address, 'note' => $o->note, 'items' => $o->items->map(fn ($i) => "{$i->qty}× {$i->name}")->all(), 'collect_cents' => $collect ? $o->total_cents : 0, 'pay_method_label' => DlCatalog::PAY_METHODS[$o->pay_method], 'change_for_cents' => $collect ? $o->change_for_cents : null] : []);
    }

    public static function payment(Payment $p): array
    {
        return ['id' => $p->id, 'order' => $p->order?->code, 'order_id' => $p->order_id, 'status' => $p->status, 'status_label' => DlCatalog::PAYMENT_STATUS[$p->status], 'amount_cents' => $p->amount_cents, 'fee_cents' => $p->fee_cents, 'method' => $p->mp_method, 'mp_payment_id' => $p->mp_payment_id, 'last_error' => $p->last_error,
            'created_at' => self::iso($p->created_at), 'approved_at' => self::iso($p->approved_at), 'refunded_at' => self::iso($p->refunded_at)];
    }

    public static function ticket(Ticket $t, bool $full = false): array
    {
        return ['id' => $t->id, 'order' => $t->order?->code, 'store' => $t->store?->name, 'subject' => $t->subject, 'subject_label' => DlCatalog::SUBJECTS[$t->subject] ?? $t->subject, 'status' => $t->status, 'updated_at' => self::iso($t->updated_at)]
            + ($full ? ['messages' => $t->messages->map(fn ($m) => ['author' => $m->author, 'body' => $m->body, 'at' => self::iso($m->created_at)])->all()] : []);
    }

    public static function courier(Courier $c, array $missing, bool $canWork): array
    {
        return ['id' => $c->id, 'code' => DlCatalog::courierCode($c->id), 'name' => $c->name, 'phone' => $c->phone, 'cpf' => $c->cpf, 'pix_key' => $c->pix_key, 'municipality_id' => $c->municipality_id, 'vehicle' => $c->vehicle, 'vehicle_model' => $c->vehicle_model, 'plate' => $c->plate, 'network' => $c->network, 'status' => $c->status,
            'status_label' => DlCatalog::COURIER_STATUS[$c->status], 'review_note' => $c->review_note, 'online' => $c->online, 'seen_at' => self::iso($c->seen_at), 'can_work' => $canWork, 'rating' => self::stars($c->rating_avg), 'reviews' => $c->rating_count, 'done_count' => $c->done_count, 'docs_needed' => array_map(fn ($k) => ['key' => $k, 'label' => DlCatalog::DOCS[$k]], DlCatalog::docsFor($c->vehicle)),
            'docs_sent' => $c->docs->where('status', '!=', 'rejected')->pluck('kind')->values(), 'docs_missing' => $missing];
    }

    /** Nome curto de quem fez a ação, para históricos da loja. */
    public static function by(?User $u): ?string
    {
        return $u ? self::shortName($u->name) : null;
    }

    public static function modes(): array
    {
        return Freight::MODES;
    }
}
