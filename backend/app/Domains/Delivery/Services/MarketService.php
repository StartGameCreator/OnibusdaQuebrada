<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Models\Banner;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Store;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Support\Geo;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Vitrine: busca, filtros e seções do início. Aberto agora, taxa e tempo dependem do horário e do endereço de quem
 * olha, então são calculados na hora com as mesmas funções do pedido. A posição do visitante não é guardada.
 */
class MarketService
{
    /** Teto de lojas analisadas por busca; a cidade ou o raio já recortam antes. */
    private const CANDIDATES = 800;

    public const PER_PAGE = 24;

    public function __construct(private readonly QuoteService $quotes) {}

    public static function like(string $t): string
    {
        return '%'.addcslashes(trim($t), '%_').'%';
    }

    /** @param array $f filtros já validados (nomes do endereço do site) */
    private function base(array $f): Builder
    {
        $q = Store::live()->with(DlView::CARD_WITH);
        if (! empty($f['q'])) {
            $t = self::like($f['q']);
            $q->where(fn ($w) => $w->whereLikeText('dl_stores.name', $t)->orWhereLikeText('dl_stores.neighborhood', $t)->orWhereIn('dl_stores.municipality_id', Municipality::query()->whereLikeText('name', $t)->select('id'))
                ->orWhereHas('categories', fn ($c) => $c->where('dl_categories.active', true)->whereLikeText('dl_categories.name', $t))
                ->orWhereIn('dl_stores.id', Product::query()->listed()->where(fn ($p) => $p->whereLikeText('name', $t)->orWhereLikeText('description', $t))->select('store_id')));
        }
        empty($f['categoria']) || $q->whereHas('categories', fn ($c) => $c->where('dl_categories.slug', $f['categoria']));
        empty($f['cidade']) || $q->whereIn('municipality_id', Municipality::where('slug', $f['cidade'])->select('id'));
        empty($f['bairro']) || $q->where('neighborhood', $f['bairro']);
        empty($f['nota']) || $q->where('rating_avg', '>=', (int) round($f['nota'] * 100));
        isset($f['minimo']) && $q->where('min_order_cents', '<=', (int) round($f['minimo'] * 100));

        return $q;
    }

    /** Lojas com as contas do momento para quem está em $point. @return Collection<int, array{s:Store, open:array, freight:?array, km:?float, promos:array}> */
    private function stores(array $f, ?array $point): Collection
    {
        $q = $this->base($f);
        if ($point && empty($f['cidade'])) {
            $km = 40;
            $dLng = $km / (111 * max(0.2, cos(deg2rad($point['lat']))));
            $q->whereBetween('lat', [$point['lat'] - $km / 111, $point['lat'] + $km / 111])->whereBetween('lng', [$point['lng'] - $dLng, $point['lng'] + $dLng]);
        }
        $rows = $q->orderByDesc('sold_count')->orderByDesc('dl_stores.id')->limit(self::CANDIDATES)->get();
        // Capacidade em uma consulta só
        $limited = $rows->whereNotNull('max_open_orders')->pluck('id');
        $busy = $limited->isEmpty() ? collect() : DB::table('dl_orders')->whereIn('store_id', $limited)->whereIn('status', ['received', 'accepted', 'preparing', 'ready_pickup', 'awaiting_courier', 'courier_assigned'])->groupBy('store_id')->selectRaw('store_id, COUNT(*) AS n')->pluck('n', 'store_id');
        $cities = City::whereIn('municipality_id', $rows->pluck('municipality_id')->unique())->get()->keyBy('municipality_id');

        return $rows->map(function (Store $s) use ($point, $busy, $cities) {
            $far = $point && $s->lat !== null ? Geo::distanceMeters($s->lat, $s->lng, $point['lat'], $point['lng']) / 1000 : null;

            return ['s' => $s, 'open' => StoreService::openNow($s, (int) ($busy[$s->id] ?? 0)), 'freight' => $point && $s->delivers ? $this->quotes->freight($s, $point, 0, $cities[$s->municipality_id] ?? null) : null, 'km' => $far, 'promos' => QuoteService::promotions($s)];
        });
    }

    /** Entrega sem custo para quem olha: taxa zero no endereço, promoção de frete ou grátis sem mínimo. */
    private static function free(array $x): bool
    {
        if (! $x['s']->delivers) {
            return false;
        }
        $promo = (bool) array_filter($x['promos'], fn ($p) => $p['kind'] === 'free_delivery');

        return $x['freight'] ? $x['freight']['fee'] === 0 || ($promo && $x['freight']['fee'] !== null) : $promo || ($x['s']->freight['mode'] ?? '') === 'fixed' && ($x['s']->freight['base_cents'] ?? 1) === 0;
    }

    private static function reaches(array $x): bool
    {
        return $x['freight'] !== null && $x['freight']['fee'] !== null;
    }

    /** @return array{0:array, 1:array} cartões e paginação */
    public function search(array $f): array
    {
        $point = isset($f['lat'], $f['lng']) ? ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'municipality_id' => $f['municipality_id'] ?? null, 'neighborhood' => $f['meu_bairro'] ?? null] : null;
        $x = $this->stores($f, $point);
        empty($f['abertas']) || $x = $x->filter(fn ($i) => $i['open']['ok']);
        empty($f['gratis']) || $x = $x->filter(fn ($i) => self::free($i));
        empty($f['promocoes']) || $x = $x->filter(fn ($i) => $i['promos'] || $i['s']->products()->listed()->whereNotNull('promo_cents')->whereColumn('promo_cents', '<', 'price_cents')->where(fn ($q) => $q->whereNull('promo_until')->orWhere('promo_until', '>', now()))->exists());
        empty($f['entrega']) || $x = $x->filter(fn ($i) => $point ? self::reaches($i) : $i['s']->delivers);
        empty($f['retirada']) || $x = $x->filter(fn ($i) => $i['s']->pickup);
        $eta = fn ($i) => $i['s']->prep_max + ($i['freight']['minutes'] ?? 0);
        // Loja aberta e que atende o endereço vem sempre antes; o resto continua visível, marcado
        $rank = fn ($i) => ($i['open']['ok'] ? 0 : 2) + ($point && $i['s']->delivers && ! self::reaches($i) ? 1 : 0);
        $key = match ($f['ordem'] ?? ($point ? 'perto' : 'relevancia')) {
            'perto' => fn ($i) => [$rank($i), $i['km'] ?? INF],
            'taxa' => fn ($i) => [$rank($i), self::free($i) ? 0 : ($i['freight']['fee'] ?? INF)],
            'tempo' => fn ($i) => [$rank($i), $eta($i)],
            'nota' => fn ($i) => [$rank($i), -($i['s']->rating_avg ?? 0), -$i['s']->rating_count],
            'pedidos' => fn ($i) => [$rank($i), -$i['s']->sold_count],
            'novidades' => fn ($i) => [$rank($i), -($i['s']->approved_at?->timestamp ?? 0)],
            default => fn ($i) => [$rank($i), $i['s']->isFeatured() ? 0 : 1, -$i['s']->sold_count, -($i['s']->rating_avg ?? 0)],
        };
        $x = $x->sortBy($key)->values();
        $page = (int) ($f['page'] ?? 1);

        return [$x->forPage($page, self::PER_PAGE)->map(fn ($i) => DlView::card($i['s'], $i))->values()->all(), ['total' => $x->count(), 'page' => $page, 'last' => max(1, (int) ceil($x->count() / self::PER_PAGE))]];
    }

    /** Produtos que batem com a busca, com a loja de cada um. */
    public function products(array $f, int $limit = 30): array
    {
        $point = isset($f['lat'], $f['lng']) ? ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng']] : null;
        $x = $this->stores(array_diff_key($f, ['q' => 1]), $point)->keyBy(fn ($i) => $i['s']->id);
        $t = self::like($f['q'] ?? '');

        return Product::listed()->with('groups.options')->whereIn('store_id', $x->keys())->where(fn ($p) => $p->whereLikeText('name', $t)->orWhereLikeText('description', $t))->orderByDesc('sold_count')->orderBy('id')->limit($limit)->get()
            ->sortBy(fn ($p) => [$x[$p->store_id]['open']['ok'] && $p->available() ? 0 : 1, -$p->sold_count])->map(fn ($p) => $this->offer($p, $x[$p->store_id]))->values()->all();
    }

    private function offer(Product $p, array $i): array
    {
        return array_intersect_key(DlView::product($p), array_flip(['id', 'name', 'description', 'price_cents', 'promo_cents', 'extra_cents', 'price_varies', 'photo', 'available'])) + ['store' => ['slug' => $i['s']->slug, 'name' => $i['s']->name, 'open' => $i['open']['ok']]];
    }

    /** Seções do início. Seção vazia não aparece no site. */
    public function home(array $f): array
    {
        $point = isset($f['lat'], $f['lng']) ? ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'municipality_id' => $f['municipality_id'] ?? null, 'neighborhood' => $f['meu_bairro'] ?? null] : null;
        $x = $this->stores($f, $point);
        $on = $x->filter(fn ($i) => $i['open']['ok']);
        $cards = fn (Collection $c) => $c->take(12)->map(fn ($i) => DlView::card($i['s'], $i))->values()->all();
        $byId = $x->keyBy(fn ($i) => $i['s']->id);
        $deals = Product::listed()->with('groups.options')->whereIn('store_id', $on->map(fn ($i) => $i['s']->id))->where('sold_out', false)->whereNotNull('promo_cents')->whereColumn('promo_cents', '<', 'price_cents')
            ->where(fn ($q) => $q->whereNull('promo_until')->orWhere('promo_until', '>', now()))->orderByRaw('(price_cents - promo_cents) DESC')->limit(24)->get()->filter(fn ($p) => $p->available())->take(12);
        $rank = fn ($i) => $i['open']['ok'] ? 0 : 1;
        $city = ! empty($f['cidade']) ? Municipality::where('slug', $f['cidade'])->value('id') : ($f['municipality_id'] ?? null);
        $hidden = $city ? (City::where('municipality_id', $city)->value('hidden_categories') ?? []) : [];
        $n = [];
        foreach ($x as $i) {
            foreach ($i['s']->categories as $c) {
                $n[$c->id] = ($n[$c->id] ?? 0) + 1;
            }
        }

        return ['total' => $x->count(), 'open' => $on->count(), 'categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get()->reject(fn ($c) => in_array($c->id, $hidden, true))->map(fn ($c) => $c->only('id', 'slug', 'name', 'icon') + ['count' => $n[$c->id] ?? 0])->values()->all(),
            'banners' => $this->banners($city), 'coupons' => $this->coupons($x->map(fn ($i) => $i['s']->id)->all()), 'deals' => $deals->map(fn ($p) => $this->offer($p, $byId[$p->store_id]))->values()->all(),
            'featured' => $cards($x->filter(fn ($i) => $i['s']->isFeatured())->sortBy($rank)), 'nearby' => $point ? $cards($x->filter(fn ($i) => self::reaches($i) || $i['s']->pickup)->sortBy(fn ($i) => [$rank($i), $i['km']])) : [], 'open_now' => $cards($on),
            'free' => $cards($x->filter(fn ($i) => self::free($i))->sortBy($rank)), 'popular' => $cards($x->filter(fn ($i) => $i['s']->sold_count > 0)->sortBy(fn ($i) => [$rank($i), -$i['s']->sold_count])), 'best' => $cards($x->filter(fn ($i) => $i['s']->rating_count > 0)->sortBy(fn ($i) => [-$i['s']->rating_avg, -$i['s']->rating_count])),
            'promos' => $cards($x->filter(fn ($i) => (bool) $i['promos'])->sortBy($rank)), 'new' => $cards($x->filter(fn ($i) => $i['s']->approved_at?->gt(now()->subDays(45)))->sortByDesc(fn ($i) => $i['s']->approved_at->timestamp))];
    }

    private function banners(?int $city): array
    {
        return Banner::with('store:id,slug,name,status,deleted_at')->where('active', true)->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('municipality_id')->when($city, fn ($w) => $w->orWhere('municipality_id', $city)))->orderBy('position')->orderBy('id')->limit(8)->get()->reject(fn ($b) => $b->store_id && $b->store?->status !== 'approved')
            ->map(fn ($b) => ['id' => $b->id, 'title' => $b->title, 'text' => $b->text, 'image' => DlView::img($b->image_path), 'link' => $b->link ?: ($b->store ? "/loja/{$b->store->slug}" : null), 'sponsored' => $b->sponsored])->values()->all();
    }

    /** Cupons públicos que valem agora: da plataforma e das lojas da lista. */
    public function coupons(array $storeIds, bool $platform = true): array
    {
        return Coupon::with(['store:id,slug,name', 'category:id,name'])->where('active', true)->where('listed', true)->whereNull('user_id')->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($q) => $q->whereNull('total_limit')->orWhereColumn('used', '<', 'total_limit'))->where(fn ($q) => $q->whereIn('store_id', $storeIds)->when($platform, fn ($w) => $w->orWhereNull('store_id')))->orderByDesc('id')->limit(30)->get()->map(fn ($c) => DlView::coupon($c))->all();
    }

    public function map(array $f): array
    {
        return $this->stores($f, null)->filter(fn ($i) => $i['s']->lat !== null)->filter(fn ($i) => empty($f['abertas']) || $i['open']['ok'])->map(fn ($i) => DlView::card($i['s'], $i))->values()->all();
    }

    /** Cidades com página: as abertas pela equipe. @return list<array> */
    public static function cities(): array
    {
        $n = Store::live()->selectRaw('municipality_id, COUNT(*) AS n')->groupBy('municipality_id')->pluck('n', 'municipality_id');

        return City::with('municipality')->where('active', true)->orderBy('position')->orderBy('id')->get()->map(fn ($c) => ['id' => $c->municipality_id, 'slug' => $c->municipality->slug, 'name' => $c->municipality->name, 'uf' => $c->municipality->uf, 'intro' => $c->intro, 'count' => (int) ($n[$c->municipality_id] ?? 0), 'courier_network' => $c->courier_network,
            'center' => $c->municipality->center_lat !== null ? [(float) $c->municipality->center_lat, (float) $c->municipality->center_lng] : null])->all();
    }
}
