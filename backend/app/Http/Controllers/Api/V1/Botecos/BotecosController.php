<?php

namespace App\Http\Controllers\Api\V1\Botecos;

use App\Domains\Botecos\Models\Award;
use App\Domains\Botecos\Models\Category;
use App\Domains\Botecos\Models\City;
use App\Domains\Botecos\Models\Edition;
use App\Domains\Botecos\Models\Entry;
use App\Domains\Botecos\Models\MenuItem;
use App\Domains\Botecos\Models\Place;
use App\Domains\Botecos\Models\Plan;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Botecos\Services\BtView;
use App\Domains\Botecos\Services\ContestService;
use App\Domains\Botecos\Services\MetricService;
use App\Domains\Botecos\Services\PlaceService;
use App\Domains\Botecos\Services\RegionService;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Botecos\Support\BtRegion;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use App\Support\Og\OgHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** Botecos da Quebrada (ADR-100): guia público, mapa, página do estabelecimento, concurso, certificados, prévia de link e sitemap. */
class BotecosController extends Controller
{
    private const PER_PAGE = 24;

    public function __construct(private readonly ContestService $contest, private readonly MetricService $metrics, private readonly RegionService $region) {}

    private function place(string $slug): Place
    {
        $p = Place::with([...BtView::CARD_WITH, 'photos', 'menu'])->where('slug', $slug)->where('status', 'published')->first();
        if (! $p) {
            throw new TrackingException('not_found', 'Estabelecimento não encontrado.', 404);
        }

        return $p;
    }

    /** Só arrays no cache (nada de objetos serializados). */
    private static function plain(array $data): array
    {
        return json_decode((string) json_encode($data), true);
    }

    private function findEdition(string $slug): Edition
    {
        $e = Edition::with('municipalities:id,name,uf', 'categories')->where('slug', $slug)->where('status', '!=', 'draft')->first();
        if (! $e) {
            throw new TrackingException('not_found', 'Edição não encontrada.', 404);
        }

        return $e;
    }

    /** GET /botecos/catalogo — listas dos formulários e filtros. */
    public function catalog(): JsonResponse
    {
        return response()->json(['data' => ['categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get(['id', 'slug', 'name', 'icon']),
            'cities' => BtRegion::active()->map(fn ($c) => BtRegion::card($c)), 'payments' => BtCatalog::PAYMENTS, 'photo_kinds' => BtCatalog::PHOTO_KINDS,
            'plans' => Plan::where('active', true)->whereNotNull('price_cents')->orderBy('position')->get(['id', 'name', 'description', 'price_cents', 'highlight'])]]);
    }

    /** GET /botecos/bairros?municipality_id= — bairros cadastrados pela equipe (sugestão no cadastro e filtro). */
    public function neighborhoods(Request $r): JsonResponse
    {
        $d = $r->validate(['municipality_id' => ['required', 'integer']]);
        $official = Neighborhood::where('municipality_id', $d['municipality_id'])->pluck('name');
        $used = Place::where('status', 'published')->where('municipality_id', $d['municipality_id'])->whereNotNull('neighborhood')->distinct()->pluck('neighborhood');

        return response()->json(['data' => $official->merge($used)->unique()->sort(SORT_LOCALE_STRING)->values()]);
    }

    /** GET /botecos/inicio — só o que existe de verdade; seção vazia não aparece no site. */
    public function home(): JsonResponse
    {
        $data = Cache::remember('bt:home', 120, function () {
            $base = fn () => Place::with(BtView::CARD_WITH)->where('status', 'published');
            $edition = Edition::with('municipalities:id,name,uf', 'categories')->where('status', '!=', 'draft')->orderByRaw("CASE WHEN status = 'published' THEN 0 ELSE 1 END")->orderByDesc('year')->orderByDesc('id')->first();
            $counts = Place::where('status', 'published')->selectRaw('category_id, count(*) as n')->groupBy('category_id')->pluck('n', 'category_id');

            return self::plain(['total' => (int) $counts->sum(), 'cities' => $this->region->entrances(),
                'categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get()->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon, 'count' => (int) ($counts[$c->id] ?? 0)]),
                'featured' => $base()->where('featured_until', '>', now())->orderByDesc('featured_until')->limit(8)->get()->map(fn ($p) => BtView::card($p)),
                'recent' => $this->region->fair(8)->map(fn ($p) => BtView::card($p)),
                'dishes' => MenuItem::with('place:id,name,slug,neighborhood')->where('active', true)->whereNotNull('photo_path')->whereHas('place', fn ($q) => $q->where('status', 'published'))->orderByDesc('id')->limit(12)->get()
                    ->map(fn ($m) => BtView::item($m) + ['place' => ['name' => $m->place->name, 'slug' => $m->place->slug, 'neighborhood' => $m->place->neighborhood]]),
                'edition' => $edition ? BtView::edition($edition) + ['participants' => $edition->entries()->where('status', 'approved')->count(), 'top' => BtView::board($edition, $this->contest)['ranking']->take(5)->values()] : null,
                'sponsors' => BtView::sponsors(null)]);
        });

        return response()->json(['data' => $data]);
    }

    private function findCity(string $slug): City
    {
        $c = BtRegion::active()->firstWhere('slug', $slug);
        if (! $c) {
            throw new TrackingException('not_found', 'Cidade não encontrada no Botecos.', 404);
        }

        return $c;
    }

    /** GET /botecos/cidades/{slug} — página da cidade: cadastros, categorias, destaques, participantes do concurso, notícias e agenda. */
    public function city(string $slug): JsonResponse
    {
        $c = $this->findCity($slug);

        return response()->json(['data' => Cache::remember("bt:city:{$c->id}", 120, fn () => self::plain($this->region->page($c)))]);
    }

    /** POST /botecos/visitas — conta a visita a uma página do portal (só a soma do dia). */
    public function pageVisit(Request $r): JsonResponse
    {
        $d = $r->validate(['page' => ['required_without:city', Rule::in(array_keys(BtCatalog::PAGES))], 'city' => ['nullable', 'string', 'max:60']]);
        $this->metrics->page(isset($d['city']) ? 'cidade-'.$this->findCity($d['city'])->municipality_id : $d['page'], $r->ip(), $r->userAgent());

        return response()->json(['ok' => true]);
    }

    private function filtered(array $f): Builder
    {
        $q = Place::query()->where('status', 'published');
        if (! empty($f['q'])) {
            $t = '%'.addcslashes(trim($f['q']), '%_').'%';
            $q->where(fn ($w) => $w->whereLikeText('name', $t)->orWhereLikeText('neighborhood', $t)
                ->orWhereIn('category_id', Category::query()->whereLikeText('name', $t)->select('id'))
                ->orWhereIn('id', MenuItem::query()->where('active', true)->where(fn ($m) => $m->whereLikeText('name', $t)->orWhereLikeText('description', $t))->select('place_id')));
        }
        if (! empty($f['category'])) {
            $q->whereIn('category_id', Category::where('slug', $f['category'])->select('id'));
        }
        foreach (['municipality_id', 'administrative_region_id', 'neighborhood'] as $k) {
            if (! empty($f[$k])) {
                $q->where($k, $f[$k]);
            }
        }
        if (! empty($f['city'])) {
            $q->whereIn('municipality_id', City::where('slug', $f['city'])->select('municipality_id'));
        }
        if (! empty($f['uf'])) {
            $q->whereHas('municipality', fn ($m) => $m->where('uf', strtoupper($f['uf'])));
        }
        if (! empty($f['delivery'])) {
            $q->where('delivery', true);
        }
        if (! empty($f['contest'])) {
            $q->whereHas('entries', fn ($e) => $e->where('status', 'approved')->whereHas('edition', fn ($x) => $x->where('status', '!=', 'draft')));
        }

        return $q;
    }

    private function filters(Request $r): array
    {
        return $r->validate(['q' => ['nullable', 'string', 'max:80'], 'category' => ['nullable', 'string', 'max:60'], 'uf' => ['nullable', 'alpha', 'size:2'], 'city' => ['nullable', 'string', 'max:60'], 'municipality_id' => ['nullable', 'integer'],
            'administrative_region_id' => ['nullable', 'integer'], 'neighborhood' => ['nullable', 'string', 'max:120'], 'delivery' => ['nullable', 'boolean'], 'contest' => ['nullable', 'boolean'], 'open_now' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-75,-28'], 'radius_km' => ['nullable', 'numeric', 'between:1,50'],
            'sort' => ['nullable', 'in:near,new,name'], 'page' => ['nullable', 'integer', 'between:1,500']]);
    }

    /**
     * GET /botecos/estabelecimentos — busca por nome, prato, bairro ou categoria. A posição de quem busca vem arredondada
     * do navegador, serve só para calcular a distância nesta resposta e não é guardada.
     */
    public function search(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $page = (int) ($f['page'] ?? 1);
        $near = isset($f['lat'], $f['lng']) ? [(float) $f['lat'], (float) $f['lng']] : null;
        $sort = $f['sort'] ?? ($near ? 'near' : 'featured');
        $q = $this->filtered($f)->with(BtView::CARD_WITH);
        match ($sort) {
            'new' => $q->orderByDesc('published_at'),
            'name' => $q->orderBy('name'),
            default => $q->orderByRaw('CASE WHEN featured_until > ? THEN 0 ELSE 1 END', [now()->toDateTimeString()])->orderByDesc('published_at'),
        };
        $q->orderBy('id');

        if (! $near && empty($f['open_now'])) {
            $p = $q->paginate(self::PER_PAGE, page: $page);

            return response()->json(['data' => collect($p->items())->map(fn ($x) => BtView::card($x)), 'meta' => ['total' => $p->total(), 'page' => $page, 'last' => $p->lastPage()]]);
        }
        if ($near && $sort === 'near') {
            $km = (float) ($f['radius_km'] ?? 30);
            $dLat = $km / 111;
            $dLng = $km / (111 * max(0.2, cos(deg2rad($near[0]))));
            $q->whereBetween('lat', [$near[0] - $dLat, $near[0] + $dLat])->whereBetween('lng', [$near[1] - $dLng, $near[1] + $dLng]);
        }
        $rows = $q->get()->map(fn (Place $x) => BtView::card($x, $near && $x->lat !== null ? BtCatalog::km($near[0], $near[1], $x->lat, $x->lng) : null));
        if (! empty($f['open_now'])) {
            $rows = $rows->filter(fn ($x) => $x['open']['open'] ?? false);
        }
        if ($near && $sort === 'near') {
            $rows = $rows->sortBy('km');
        }

        return response()->json(['data' => $rows->forPage($page, self::PER_PAGE)->values(), 'meta' => ['total' => $rows->count(), 'page' => $page, 'last' => max(1, (int) ceil($rows->count() / self::PER_PAGE))]]);
    }

    /** GET /botecos/mapa — pontos leves para o mapa (mesmos filtros da busca). */
    public function map(Request $r): JsonResponse
    {
        $limit = 2000;
        $q = $this->filtered($this->filters($r))->whereNotNull('lat');
        $total = (clone $q)->count();
        $rows = $q->with('category:id,slug,name,icon')->orderByDesc('published_at')->limit($limit)->get(['id', 'slug', 'name', 'category_id', 'neighborhood', 'lat', 'lng', 'hours', 'cover_path', 'featured_until', 'featured_kind']);

        return response()->json(['data' => $rows->map(fn (Place $p) => ['slug' => $p->slug, 'name' => $p->name, 'category' => $p->category?->name, 'neighborhood' => $p->neighborhood, 'lat' => $p->lat, 'lng' => $p->lng,
            'open' => BtView::openStatus($p)['open'] ?? null, 'cover' => BtMedia::url($p->cover_path)]), 'meta' => ['total' => $total, 'shown' => $rows->count()]]);
    }

    public function show(string $slug): JsonResponse
    {
        return response()->json(['data' => BtView::full($this->place($slug))]);
    }

    /** POST /botecos/estabelecimentos/{slug}/visita — conta a visita da página. */
    public function visit(Request $r, string $slug): JsonResponse
    {
        $this->metrics->bump($this->place($slug), 'views', $r->ip(), $r->userAgent());

        return response()->json(['ok' => true]);
    }

    /** GET /botecos/estabelecimentos/{slug}/ir/{alvo} — conta o clique e leva ao WhatsApp, à rota no Google Maps ou à rede social. */
    public function go(Request $r, string $slug, string $target): RedirectResponse
    {
        $p = $this->place($slug);
        $url = match ($target) {
            'whatsapp' => $p->whatsapp ? "https://wa.me/55{$p->whatsapp}?text=".rawurlencode("Olá! Vi o {$p->name} no Botecos da Quebrada.") : null,
            'rota' => 'https://www.google.com/maps/dir/?api=1&destination='.rawurlencode($p->lat !== null ? "{$p->lat},{$p->lng}" : implode(', ', array_filter([$p->address, $p->neighborhood, $p->municipality?->name, $p->municipality?->uf]))),
            'google' => $p->google_url,
            'instagram' => $p->instagram ? "https://www.instagram.com/{$p->instagram}/" : null,
            'facebook' => $p->facebook,
            default => null,
        };
        if (! $url) {
            return redirect()->away(BtView::site("/estabelecimento/{$p->slug}"));
        }
        $this->metrics->bump($p, match ($target) {
            'whatsapp' => 'whatsapp', 'rota', 'google' => 'maps', default => 'social'
        }, $r->ip(), $r->userAgent());

        return redirect()->away($url)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    // ------------------------------------------------------------------ concurso

    public function editions(): JsonResponse
    {
        return response()->json(['data' => Edition::with('municipalities:id,name,uf', 'categories')->where('status', '!=', 'draft')->orderByDesc('year')->orderByDesc('id')->get()->map(fn ($e) => BtView::edition($e))]);
    }

    public function edition(string $slug): JsonResponse
    {
        $e = $this->findEdition($slug);

        return response()->json(['data' => BtView::editionFull($e) + Cache::remember("bt:board:{$e->id}:".($e->updated_at?->timestamp), 60, fn () => self::plain(BtView::board($e, $this->contest)))]);
    }

    private function certificateData(string $code): array
    {
        $a = str_starts_with($code, 'PR-') ? Award::with('entry.place.municipality', 'entry.edition', 'entry.category', 'prize')->where('code', $code)->first() : null;
        $en = $a?->entry ?? (str_starts_with($code, 'CB-') ? Entry::with('place.municipality', 'edition', 'category')->where('code', $code)->first() : null);
        if (! $en || $en->status !== 'approved' || $en->edition->status === 'draft' || ($a && $en->edition->status !== 'finished')) {
            throw new TrackingException('not_found', 'Certificado não encontrado. Confira o código.', 404);
        }

        return ['code' => $code, 'kind' => $a ? 'award' : 'participation', 'title' => $a?->title, 'position' => $a?->prize?->place_position, 'position_in' => $a?->prize?->per_city ? $en->place->municipality?->name : ($a?->prize?->edition_category_id ? $en->category?->name : null), 'place' => $en->place->name, 'place_slug' => $en->place->status === 'published' ? $en->place->slug : null,
            'city' => $en->place->municipality ? "{$en->place->municipality->name}/{$en->place->municipality->uf}" : null, 'dish' => $en->dish_name, 'category' => $en->category?->name, 'edition' => $en->edition->name, 'year' => $en->edition->year,
            'edition_slug' => $en->edition->slug, 'issued_at' => ($a ? $en->edition->results_at : $en->approved_at)?->toIso8601String()];
    }

    /** GET /botecos/certificados/{code} — confere e mostra o certificado de participação ou de prêmio. */
    public function certificate(string $code): JsonResponse
    {
        return response()->json(['data' => $this->certificateData(strtoupper($code))]);
    }

    /** GET /botecos/selo/{code}.svg — selo digital para o estabelecimento usar nas redes e no próprio site. */
    public function seal(string $code): Response
    {
        $c = $this->certificateData(strtoupper($code));
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $top = $c['kind'] === 'award' ? 'PREMIADO' : 'PARTICIPANTE';
        $name = mb_strlen($c['place']) > 26 ? mb_substr($c['place'], 0, 25).'…' : $c['place'];
        $size = mb_strlen($name) > 18 ? 24 : 30;
        $svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 400 400" width="800" height="800" role="img" aria-label="'.$e("{$top}: {$c['place']} · {$c['edition']}").'">'
            .'<circle cx="200" cy="200" r="196" fill="#FFD500"/><circle cx="200" cy="200" r="184" fill="#171717"/><circle cx="200" cy="200" r="168" fill="none" stroke="#FFD500" stroke-width="3" stroke-dasharray="2 9" stroke-linecap="round"/>'
            .'<g transform="translate(163 52)" fill="#FFD500"><path d="M6 22h48v58a8 8 0 0 1-8 8H14a8 8 0 0 1-8-8z"/><path d="M54 34h8a12 12 0 0 1 12 12v14a12 12 0 0 1-12 12h-8v-9h6a5 5 0 0 0 5-5V48a5 5 0 0 0-5-5h-6z"/><path fill="#FFFFFF" d="M4 24a11 11 0 0 1 9-17 14 14 0 0 1 25-2 11 11 0 0 1 18 9 8 8 0 0 1 0 12H8z"/></g>'
            .'<g font-family="Arial Black, Arial, sans-serif" text-anchor="middle" font-weight="900"><text x="200" y="188" font-size="38" fill="#FFFFFF" letter-spacing="1">'.$top.'</text>'
            .'<text x="200" y="230" font-size="'.$size.'" fill="#FFD500">'.$e($name).'</text>'
            .'<text x="200" y="268" font-size="17" fill="#FFFFFF" font-weight="700">'.$e(mb_substr((string) $c['edition'], 0, 34)).'</text><text x="200" y="306" font-size="28" fill="#FFFFFF">'.$c['year'].'</text>'
            .'<text x="200" y="334" font-size="13" fill="#FFD500" font-weight="700">'.$e($c['code']).'</text></g></svg>';

        return response($svg, 200, ['Content-Type' => 'image/svg+xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=3600', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    // ------------------------------------------------------------------ prévia de link e SEO

    private function siteInfo(): array
    {
        return ['name' => 'Botecos da Quebrada', 'tagline' => 'Botecos da Quebrada: bares, restaurantes e comida boa perto de você',
            'desc' => 'Ache bares, restaurantes, lanchonetes e espetinhos da quebrada: cardápio, horário, mapa e WhatsApp direto com o dono.', 'url' => BtView::site()];
    }

    private function image(?string $path, string $alt): array
    {
        $img = $path ? OgCoverImage::from(BtMedia::diskName(), $path, PlaceService::OG_FOLDER) : null;

        return $img ? ['image' => $img['url'], 'image_type' => $img['type'], 'image_width' => $img['width'], 'image_height' => $img['height'], 'image_alt' => $alt] : [];
    }

    /** GET /botecos/og/estabelecimento/{slug} — página para robôs: Open Graph, Schema.org e o conteúdo em texto. */
    public function ogPlace(string $slug): Response
    {
        $p = $this->place($slug);
        $where = implode(', ', array_filter([$p->neighborhood, $p->municipality ? "{$p->municipality->name}/{$p->municipality->uf}" : null]));
        $desc = $p->about ? mb_substr((string) preg_replace('/\s+/', ' ', $p->about), 0, 200) : "{$p->category?->name} em {$where}. Veja cardápio, horário, mapa e WhatsApp.";
        $url = BtView::site("/estabelecimento/{$p->slug}");
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $body = '<h1>'.$e($p->name).'</h1><p>'.$e("{$p->category?->name} · {$where}").'</p><p>'.nl2br($e($p->about)).'</p><p>'.$e($p->address).'</p>';
        foreach ($p->menu->where('active', true)->groupBy('section') as $section => $items) {
            $body .= '<h2>'.$e((string) $section).'</h2><ul>'.$items->map(fn ($m) => '<li>'.$e($m->name.($m->price_cents !== null ? ' — R$ '.number_format($m->price_cents / 100, 2, ',', '.') : '').($m->description ? ". {$m->description}" : '')).'</li>')->implode('').'</ul>';
        }

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => $p->name.($where ? " · {$where}" : ''), 'page_title' => "{$p->name} — {$p->category?->name} em {$where} | Botecos da Quebrada", 'description' => $desc,
            'url' => $url, 'jsonld' => self::schema($p, $url), 'body' => $body] + $this->image($p->cover_path, $p->name));
    }

    /** Schema.org do estabelecimento (o site monta o mesmo bloco no navegador). */
    public static function schema(Place $p, string $url): array
    {
        $type = match ($p->category?->slug) {
            'bares-e-botecos' => 'BarOrPub', 'lanchonetes', 'hamburguerias', 'pastelarias' => 'FastFoodRestaurant', 'sorveterias-e-acai' => 'IceCreamShop', 'docerias-e-cafeterias' => 'CafeOrCoffeeShop',
            'distribuidoras-e-conveniencias' => 'ConvenienceStore', default => 'Restaurant'
        };
        $days = ['mon' => 'Monday', 'tue' => 'Tuesday', 'wed' => 'Wednesday', 'thu' => 'Thursday', 'fri' => 'Friday', 'sat' => 'Saturday', 'sun' => 'Sunday'];
        $hours = [];
        foreach ($days as $k => $name) {
            foreach ($p->hours[$k] ?? [] as [$a, $b]) {
                $hours[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $name, 'opens' => $a, 'closes' => $b === '24:00' ? '23:59' : $b];
            }
        }

        return array_filter(['@context' => 'https://schema.org', '@type' => $type, '@id' => $url, 'url' => $url, 'name' => $p->name, 'description' => $p->about, 'image' => BtMedia::url($p->cover_path), 'telephone' => $p->phone ? "+55{$p->phone}" : null,
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => implode(', ', array_filter([$p->address, $p->neighborhood])), 'addressLocality' => $p->municipality?->name, 'addressRegion' => $p->municipality?->uf, 'postalCode' => $p->zip, 'addressCountry' => 'BR']),
            'geo' => $p->lat !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $p->lat, 'longitude' => $p->lng] : null, 'openingHoursSpecification' => $hours ?: null,
            'hasMenu' => $type !== 'ConvenienceStore' && $p->menu->where('active', true)->isNotEmpty() ? "{$url}#cardapio" : null,
            'sameAs' => array_values(array_filter([$p->instagram ? "https://www.instagram.com/{$p->instagram}/" : null, $p->facebook])) ?: null]);
    }

    /** GET /botecos/og/cidade/{slug} — prévia da página da cidade, com a lista de lugares em texto. */
    public function ogCity(string $slug): Response
    {
        $c = $this->findCity($slug);
        $full = "{$c->municipality?->name}/{$c->municipality?->uf}";
        $e = fn (?string $v) => htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $places = Place::with('category:id,name')->where('status', 'published')->where('municipality_id', $c->municipality_id)->orderBy('name')->limit(200)->get();
        $body = '<h1>'.$e("Botecos de {$c->municipality?->name}").'</h1><p>'.$e($c->intro).'</p><ul>'
            .$places->map(fn ($p) => '<li><a href="'.$e(BtView::site("/estabelecimento/{$p->slug}")).'">'.$e($p->name).'</a> '.$e(implode(', ', array_filter([$p->category?->name, $p->neighborhood]))).'</li>')->implode('').'</ul>';

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "Botecos de {$full}", 'page_title' => "Bares, restaurantes e botecos em {$full} | Botecos da Quebrada",
            'description' => $c->intro ?: "Onde comer em {$c->municipality?->name}: bares, restaurantes e lanches com cardápio, horário, mapa e WhatsApp.", 'url' => BtView::site("/{$c->slug}"), 'body' => $body]
            + $this->image($places->firstWhere('cover_path', '!=', null)?->cover_path, "Botecos de {$full}"));
    }

    /** GET /botecos/og/concurso/{slug} */
    public function ogEdition(string $slug): Response
    {
        $e = $this->findEdition($slug);

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => $e->name, 'page_title' => "{$e->name} | Botecos da Quebrada", 'description' => $e->summary ?: 'Concurso de comida de boteco da quebrada: participantes, regulamento, prêmios e resultado.',
            'url' => BtView::site("/concurso/{$e->slug}"), 'body' => '<h1>'.htmlspecialchars($e->name, ENT_QUOTES, 'UTF-8').'</h1><p>'.nl2br(htmlspecialchars((string) $e->summary, ENT_QUOTES, 'UTF-8')).'</p>'] + $this->image($e->cover_path, $e->name));
    }

    /** GET /botecos/sitemap.xml — servido em botecos.daquebrada.app.br/sitemap.xml pelo Nginx. */
    public function sitemap(): Response
    {
        $xml = Cache::remember('bt:sitemap', 900, function () {
            $u = fn (string $path, ?string $mod = null) => '<url><loc>'.htmlspecialchars(BtView::site($path), ENT_XML1).'</loc>'.($mod ? "<lastmod>{$mod}</lastmod>" : '').'</url>';
            $out = $u('/').$u('/estabelecimentos').$u('/mapa').$u('/concurso').$u('/cadastrar');
            foreach (City::where('active', true)->orderBy('position')->pluck('slug') as $s) {
                $out .= $u("/{$s}");
            }
            foreach (Category::where('active', true)->orderBy('position')->pluck('slug') as $s) {
                $out .= $u("/categoria/{$s}");
            }
            foreach (Edition::where('status', '!=', 'draft')->orderByDesc('id')->get(['slug', 'updated_at']) as $e) {
                $out .= $u("/concurso/{$e->slug}", $e->updated_at?->format('Y-m-d'));
            }
            foreach (Place::where('status', 'published')->orderByDesc('published_at')->limit(45000)->get(['slug', 'updated_at']) as $p) {
                $out .= $u("/estabelecimento/{$p->slug}", $p->updated_at?->format('Y-m-d'));
            }

            return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$out.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
