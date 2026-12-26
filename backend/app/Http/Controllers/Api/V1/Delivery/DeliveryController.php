<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Botecos\Engine\Hours;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Delivery\Engine\Rating;
use App\Domains\Delivery\Models\Address;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Services\DlNotifier;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\MarketService;
use App\Domains\Delivery\Services\QuoteService;
use App\Domains\Delivery\Services\ReportService;
use App\Domains\Delivery\Services\StoreService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use App\Support\Og\OgHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/** Delivery Food da Quebrada (ADR-107): vitrine, página da loja, cotação da sacola, prévia de link e sitemap. */
class DeliveryController extends Controller
{
    public function __construct(private readonly MarketService $market, private readonly QuoteService $quotes, private readonly ReportService $reports) {}

    private function store(string $slug): Store
    {
        return Store::live()->with([...DlView::CARD_WITH, 'sections'])->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Loja não encontrada.', 404);
    }

    /** GET /delivery/catalogo — listas dos formulários e o que está ligado. */
    public function catalog(DlNotifier $notifier): JsonResponse
    {
        return response()->json(['data' => ['categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get(['id', 'slug', 'name', 'icon', 'regulated']), 'cities' => MarketService::cities(), 'pay_methods' => DlCatalog::PAY_METHODS, 'report_reasons' => DlCatalog::REPORT_REASONS, 'subjects' => DlCatalog::SUBJECTS,
            'store_criteria' => Rating::STORE, 'courier_criteria' => Rating::COURIER, 'vehicles' => DlCatalog::VEHICLES, 'docs' => DlCatalog::DOCS, 'member_roles' => array_diff_key(DlCatalog::MEMBER_ROLES, ['owner' => 1]), 'group_kinds' => DlCatalog::GROUP_KINDS, 'freight_modes' => DlView::modes(), 'modes' => DlCatalog::MODES,
            'tracking_hosts' => DlCatalog::TRACKING_HOSTS, 'push_key' => $notifier->channels()['push'] ? config('services.webpush.public_key') : null]]);
    }

    private function filters(Request $r): array
    {
        return $r->validate(['q' => ['nullable', 'string', 'max:80'], 'categoria' => ['nullable', 'string', 'max:60'], 'cidade' => ['nullable', 'string', 'max:140'], 'bairro' => ['nullable', 'string', 'max:120'], 'nota' => ['nullable', 'numeric', 'between:1,5'], 'minimo' => ['nullable', 'numeric', 'between:0,10000'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-75,-28'], 'municipality_id' => ['nullable', 'integer'], 'meu_bairro' => ['nullable', 'string', 'max:120'],
            'abertas' => ['nullable', 'boolean'], 'gratis' => ['nullable', 'boolean'], 'promocoes' => ['nullable', 'boolean'], 'entrega' => ['nullable', 'boolean'], 'retirada' => ['nullable', 'boolean'], 'ordem' => ['nullable', 'in:relevancia,perto,taxa,tempo,nota,pedidos,novidades'], 'page' => ['nullable', 'integer', 'between:1,200']]);
    }

    public function home(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->market->home(array_intersect_key($this->filters($r), array_flip(['cidade', 'lat', 'lng', 'municipality_id', 'meu_bairro']))) + ['cities' => MarketService::cities()]]);
    }

    public function search(Request $r): JsonResponse
    {
        [$rows, $meta] = $this->market->search($this->filters($r));

        return response()->json(['data' => $rows, 'meta' => $meta]);
    }

    public function products(Request $r): JsonResponse
    {
        $f = $this->filters($r);

        return response()->json(['data' => mb_strlen(trim($f['q'] ?? '')) < 2 ? [] : $this->market->products($f)]);
    }

    public function map(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->market->map($this->filters($r))]);
    }

    public function city(string $slug): JsonResponse
    {
        $m = Municipality::where('slug', $slug)->first();
        $c = $m ? City::where('municipality_id', $m->id)->where('active', true)->first() : null;
        if (! $c) {
            throw new TrackingException('not_found', 'O Delivery Food ainda não atende esta cidade.', 404);
        }

        return response()->json(['data' => ['id' => $m->id, 'slug' => $m->slug, 'name' => $m->name, 'uf' => $m->uf, 'intro' => $c->intro, 'count' => Store::live()->where('municipality_id', $m->id)->count(), 'center' => $m->center_lat !== null ? [(float) $m->center_lat, (float) $m->center_lng] : null,
            'neighborhoods' => Store::live()->where('municipality_id', $m->id)->whereNotNull('neighborhood')->distinct()->orderBy('neighborhood')->pluck('neighborhood')]]);
    }

    /** GET /delivery/bairros?municipality_id= — sugestões dos endereços (lista oficial e bairros já usados por lojas). */
    public function neighborhoods(Request $r): JsonResponse
    {
        $id = (int) $r->validate(['municipality_id' => ['required', 'integer']])['municipality_id'];

        return response()->json(['data' => Neighborhood::where('municipality_id', $id)->pluck('name')->merge(Store::live()->where('municipality_id', $id)->whereNotNull('neighborhood')->distinct()->pluck('neighborhood'))->unique()->sort(SORT_LOCALE_STRING)->values()]);
    }

    public function coupons(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $ids = Store::live()->when($f['cidade'] ?? null, fn ($q, $c) => $q->whereIn('municipality_id', Municipality::where('slug', $c)->select('id')))->orderByDesc('sold_count')->limit(500)->pluck('id')->all();

        return response()->json(['data' => $this->market->coupons($ids)]);
    }

    // ------------------------------------------------------------------ página da loja

    public function show(Request $r, string $slug): JsonResponse
    {
        $s = $this->store($slug);
        $f = $this->filters($r);
        $freight = isset($f['lat'], $f['lng']) && $s->delivers ? $this->quotes->freight($s, ['lat' => (float) $f['lat'], 'lng' => (float) $f['lng'], 'municipality_id' => $f['municipality_id'] ?? null, 'neighborhood' => $f['meu_bairro'] ?? null], 0) : null;

        return response()->json(['data' => DlView::full($s, $this->quotes->methods($s), ['freight' => $freight]) + ['coupons' => $this->market->coupons([$s->id], false)]]);
    }

    public function reviews(Request $r, string $slug): JsonResponse
    {
        $s = $this->store($slug);
        $p = Review::with('user:id,name')->where('store_id', $s->id)->where('status', 'visible')->orderByDesc('id')->paginate(10);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => DlView::review($x)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage(), 'average' => DlView::stars($s->rating_avg)]]);
    }

    /**
     * POST /delivery/lojas/{slug}/cotacao — total da sacola. Com login aceita o endereço guardado e confere cupom por
     * pessoa; sem login, o ponto vem arredondado do navegador e não é guardado.
     */
    public function quote(Request $r, string $slug): JsonResponse
    {
        $s = $this->store($slug);
        $u = $r->user('sanctum');
        $d = $r->validate(self::cart() + ['lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-75,-28'], 'municipality_id' => ['nullable', 'integer'], 'neighborhood' => ['nullable', 'string', 'max:120']]);
        $point = null;
        if ($u && ! empty($d['address_id'])) {
            $a = Address::where('user_id', $u->id)->findOrFail($d['address_id']);
            $point = $a->latLng() + $a->only('municipality_id', 'neighborhood');
        } elseif (isset($d['lat'], $d['lng'])) {
            $point = ['lat' => (float) $d['lat'], 'lng' => (float) $d['lng'], 'municipality_id' => $d['municipality_id'] ?? null, 'neighborhood' => $d['neighborhood'] ?? null];
        }
        $q = $this->quotes->quote($s, $u, ['kind' => $d['kind'], 'items' => $d['items'], 'coupon' => $d['coupon'] ?? null, 'use_points' => ! empty($d['use_points']), 'point' => $point]);
        $this->reports->bump($s, 'carts', $r);
        // Comissão é assunto entre a loja e a plataforma; quem pagou cada desconto também
        unset($q['commission'], $q['discount_store_cents'], $q['discount_platform_cents']);
        $q['discounts'] = array_map(fn ($x) => ['type' => $x['type'], 'label' => $x['label'], 'cents' => $x['cents']], $q['discounts']);
        $q['coupon'] = $q['coupon'] ? DlView::coupon($q['coupon']) : null;

        return response()->json(['data' => $q + ['open' => StoreService::openNow($s), 'methods' => array_map(fn ($m) => ['key' => $m, 'label' => DlCatalog::PAY_METHODS[$m]], $this->quotes->methods($s)), 'loyalty' => ! empty($s->loyalty['enabled']) ? array_diff_key($s->loyalty, ['enabled' => 1]) : null, 'receiver' => $s->name]]);
    }

    /** Sacola: só ids e quantidades; preço nunca vem do navegador. */
    public static function cart(): array
    {
        return ['kind' => ['required', 'in:delivery,pickup'], 'items' => ['required', 'array', 'min:1', 'max:60'], 'items.*.product_id' => ['required', 'integer'], 'items.*.qty' => ['required', 'integer', 'between:1,99'], 'items.*.options' => ['nullable', 'array', 'max:60'], 'items.*.options.*' => ['integer', 'between:1,50'], 'items.*.note' => ['nullable', 'string', 'max:200'],
            'coupon' => ['nullable', 'string', 'max:30'], 'use_points' => ['nullable', 'boolean'], 'address_id' => ['nullable', 'integer']];
    }

    public function touch(Request $r, string $slug): JsonResponse
    {
        $this->reports->bump($this->store($slug), 'views', $r);

        return response()->json(['ok' => true]);
    }

    /** GET /delivery/lojas/{slug}/ir/{whatsapp|rota} — o número da loja nunca aparece na página. */
    public function go(Request $r, string $slug, string $target): RedirectResponse
    {
        $s = $this->store($slug);
        if ($target === 'whatsapp' && $s->whatsapp) {
            $this->reports->bump($s, 'whatsapp', $r);
            $code = $r->query('pedido');
            $text = is_string($code) && preg_match('/^DF-[A-Z0-9]{8}$/', $code) ? "Olá! É sobre o pedido {$code} no Delivery Food da Quebrada." : 'Olá! Vi a loja de vocês no Delivery Food da Quebrada.';
            $url = "https://wa.me/55{$s->whatsapp}?text=".rawurlencode($text);
        } elseif ($target === 'rota' && $s->lat !== null) {
            $url = "https://www.google.com/maps/dir/?api=1&destination={$s->lat},{$s->lng}";
        }

        return redirect()->away($url ?? DlView::site("/loja/{$s->slug}"))->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    // ------------------------------------------------------------------ prévia de link e SEO

    private function siteInfo(): array
    {
        return ['name' => 'Delivery Food da Quebrada', 'tagline' => 'Delivery Food da Quebrada: peça das lojas do seu bairro', 'url' => DlView::site(), 'desc' => 'Restaurantes, mercados, farmácias e lojas do seu bairro com entrega ou retirada. Peça e acompanhe pelo site.'];
    }

    private static function e(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function image(?Store $s): array
    {
        $img = $s?->cover_path && $s->cover_widths ? OgCoverImage::from(BtMedia::diskName(), "{$s->cover_path}-".max($s->cover_widths).'.webp', 'delivery/og') : null;

        return $img ? ['image' => $img['url'], 'image_type' => $img['type'], 'image_width' => $img['width'], 'image_height' => $img['height'], 'image_alt' => $s->name] : [];
    }

    public function ogStore(string $slug): Response
    {
        $s = $this->store($slug);
        $city = $s->municipality ? "{$s->municipality->name}/{$s->municipality->uf}" : '';
        $kind = $s->mainCategory?->name ?? 'Delivery';
        $url = DlView::site("/loja/{$s->slug}");
        $full = DlView::full($s, []);
        $body = '<h1>'.self::e($s->name).'</h1><p>'.self::e($s->categories->pluck('name')->join(', ')).'</p><p>'.nl2br(self::e($s->about)).'</p><p>'.self::e(DlView::address($s)).'</p>';
        foreach ($full['sections'] as $x) {
            $body .= '<h2>'.self::e($x['name']).'</h2><ul>'.collect($x['products'])->map(fn ($p) => '<li>'.self::e("{$p['name']}: ".DlCatalog::brl($p['promo_cents'] ?? $p['price_cents']).($p['description'] ? ". {$p['description']}" : '')).'</li>')->implode('').'</ul>';
        }

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "{$s->name} · {$city}", 'page_title' => "{$s->name}: {$kind} em {$city} | Delivery Food da Quebrada", 'description' => $s->about ? mb_substr((string) preg_replace('/\s+/', ' ', $s->about), 0, 200) : "{$kind} em {$city}. Veja o cardápio e peça online.", 'url' => $url,
            'jsonld' => $this->schema($s, $url), 'body' => $body] + $this->image($s));
    }

    private function schema(Store $s, string $url): array
    {
        $hours = [];
        foreach (array_combine(Hours::DAYS, ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']) as $k => $name) {
            foreach ($s->hours[$k] ?? [] as [$a, $b]) {
                $hours[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $name, 'opens' => $a, 'closes' => $b === '24:00' ? '23:59' : $b];
            }
        }
        $food = in_array($s->mainCategory?->slug, ['mercados', 'pet-shops', 'farmacias', 'conveniencias', 'hortifrutis', 'bebidas', 'acougues'], true) ? 'Store' : 'Restaurant';

        return array_filter(['@context' => 'https://schema.org', '@type' => $food, '@id' => $url, 'url' => $url, 'name' => $s->name, 'description' => $s->about, 'telephone' => $s->phone ? "+55{$s->phone}" : null,
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => implode(', ', array_filter([$s->address, $s->address_number, $s->neighborhood])), 'addressLocality' => $s->municipality?->name, 'addressRegion' => $s->municipality?->uf, 'postalCode' => $s->zip, 'addressCountry' => 'BR']),
            'geo' => $s->lat !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $s->lat, 'longitude' => $s->lng] : null, 'openingHoursSpecification' => $hours ?: null,
            'aggregateRating' => $s->rating_count ? ['@type' => 'AggregateRating', 'ratingValue' => round($s->rating_avg / 100, 1), 'reviewCount' => $s->rating_count, 'bestRating' => 5, 'worstRating' => 1] : null]);
    }

    private function ogList(string $title, string $path, string $desc, $list): Response
    {
        $body = '<h1>'.self::e($title).'</h1><p>'.self::e($desc).'</p><ul>'.$list->map(fn ($s) => '<li><a href="'.self::e(DlView::site("/loja/{$s->slug}")).'">'.self::e($s->name).'</a> '.self::e(implode(', ', array_filter([$s->mainCategory?->name, $s->neighborhood, $s->municipality?->name]))).'</li>')->implode('').'</ul>';

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => $title, 'page_title' => "{$title} | Delivery Food da Quebrada", 'description' => $desc, 'url' => DlView::site($path), 'body' => $body] + $this->image($list->first(fn ($s) => $s->cover_path)));
    }

    public function ogCity(string $slug): Response
    {
        $c = $this->city($slug)->getData(true)['data'];
        $list = Store::live()->with(DlView::CARD_WITH)->where('municipality_id', $c['id'])->orderBy('name')->limit(200)->get();

        return $this->ogList("Delivery em {$c['name']}/{$c['uf']}", "/cidade/{$slug}", $c['intro'] ?: "Restaurantes, mercados e lojas de {$c['name']} com entrega e retirada.", $list);
    }

    public function ogCategory(string $slug): Response
    {
        $c = Category::where('slug', $slug)->where('active', true)->first() ?? throw new TrackingException('not_found', 'Categoria não encontrada.', 404);
        $list = Store::live()->with(DlView::CARD_WITH)->whereHas('categories', fn ($q) => $q->where('dl_categories.id', $c->id))->orderBy('name')->limit(200)->get();

        return $this->ogList("{$c->name} com entrega", "/categoria/{$slug}", "{$c->name} perto de você: cardápio, taxa, tempo e avaliações.", $list);
    }

    /** GET /delivery/sitemap.xml — servido em deliveryfood.daquebrada.app.br/sitemap.xml pelo Nginx. */
    public function sitemap(): Response
    {
        $xml = Cache::remember('dl:sitemap', 900, function () {
            $u = fn (string $path, ?string $mod = null) => '<url><loc>'.htmlspecialchars(DlView::site($path), ENT_XML1).'</loc>'.($mod ? "<lastmod>{$mod}</lastmod>" : '').'</url>';
            $out = implode('', array_map($u, ['/', '/lojas', '/mapa', '/cupons', '/cadastrar', '/entregador', '/privacidade']));
            foreach (MarketService::cities() as $c) {
                $out .= $u("/cidade/{$c['slug']}");
            }
            foreach (Category::where('active', true)->orderBy('position')->pluck('slug') as $s) {
                $out .= $u("/categoria/{$s}");
            }
            foreach (Store::live()->orderByDesc('approved_at')->limit(45000)->get(['slug', 'updated_at']) as $s) {
                $out .= $u("/loja/{$s->slug}", $s->updated_at?->format('Y-m-d'));
            }

            return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$out.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
