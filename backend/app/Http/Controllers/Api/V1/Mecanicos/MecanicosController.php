<?php

namespace App\Http\Controllers\Api\V1\Mecanicos;

use App\Domains\Barbearia\Engine\Slots;
use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Botecos\Support\BtCatalog;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\Neighborhood;
use App\Domains\Mecanica\Engine\Reputation;
use App\Domains\Mecanica\Models\Category;
use App\Domains\Mecanica\Models\City;
use App\Domains\Mecanica\Models\Review;
use App\Domains\Mecanica\Models\Service;
use App\Domains\Mecanica\Models\Workshop;
use App\Domains\Mecanica\Services\BookingService;
use App\Domains\Mecanica\Services\MeMetrics;
use App\Domains\Mecanica\Services\MeView;
use App\Domains\Mecanica\Services\WorkshopService;
use App\Domains\Mecanica\Support\MeCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use App\Integrations\Google\PlacesClient;
use App\Support\Og\OgCoverImage;
use App\Support\Og\OgHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Mecânicos da Quebrada (ADR-102): busca, mapa, página da oficina, contatos, prévia de link e sitemap. */
class MecanicosController extends Controller
{
    private const PER_PAGE = 24;

    /** Quantas oficinas consultar no Google por busca com filtro ou ordem pela nota (cada uma é cobrada). */
    private const GOOGLE_CANDIDATES = 20;

    public function __construct(private readonly MeMetrics $metrics, private readonly PlacesClient $places, private readonly BookingService $bookings) {}

    private function workshop(string $slug): Workshop
    {
        return Workshop::live()->with([...MeView::CARD_WITH, 'services.category:id,name', 'videos'])->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Oficina não encontrada.', 404);
    }

    /** Só arrays no cache (nada de objetos serializados). */
    private static function plain(array $data): array
    {
        return json_decode((string) json_encode($data), true);
    }

    /** GET /mecanicos/catalogo — listas dos formulários e filtros, e o que do Google está ligado. */
    public function catalog(): JsonResponse
    {
        $ratings = $this->places->ratingsEnabled();

        return response()->json(['data' => ['categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get(['id', 'slug', 'name', 'icon']), 'cities' => $this->cities(),
            'photo_kinds' => MeCatalog::PHOTO_KINDS, 'video_kinds' => MeCatalog::VIDEO_KINDS, 'resource_kinds' => MeCatalog::RESOURCE_KINDS, 'block_kinds' => MeCatalog::BLOCK_KINDS, 'report_reasons' => MeCatalog::REPORT_REASONS,
            'criteria' => Reputation::CRITERIA, 'google_states' => MeCatalog::GOOGLE_STATES, 'whatsapp_message' => MeCatalog::WHATSAPP_MESSAGE, 'member_roles' => MeCatalog::MEMBER_ROLES,
            'google' => ['ratings' => $ratings, 'search' => $this->places->searchEnabled(), 'maps_key' => config('services.google_maps.browser_key') ?: null, 'map_id' => config('services.google_maps.map_id') ?: null]]]);
    }

    /** Cidades com página: as escolhidas pela equipe e qualquer outra que já tenha oficina aprovada. */
    private function cities(): array
    {
        $counts = Workshop::live()->whereNotNull('municipality_id')->selectRaw('municipality_id, count(*) as n')->groupBy('municipality_id')->pluck('n', 'municipality_id');
        $picked = City::where('active', true)->orderBy('position')->orderBy('id')->pluck('municipality_id')->all();
        $ids = array_values(array_unique([...$picked, ...$counts->keys()->all()]));
        $rows = Municipality::whereIn('id', $ids)->get(['id', 'name', 'uf', 'slug', 'center_lat', 'center_lng'])->keyBy('id');

        return collect($ids)->filter(fn ($id) => isset($rows[$id]))->map(fn ($id) => ['id' => $id, 'slug' => $rows[$id]->slug, 'name' => $rows[$id]->name, 'uf' => $rows[$id]->uf, 'count' => (int) ($counts[$id] ?? 0),
            'center' => $rows[$id]->center_lat !== null ? [(float) $rows[$id]->center_lat, (float) $rows[$id]->center_lng] : null])->values()->all();
    }

    /** GET /mecanicos/inicio — só o que existe de verdade; seção vazia não aparece no site. */
    public function home(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('me:home', 120, function () {
            $base = fn () => Workshop::live()->with(MeView::CARD_WITH);
            $counts = DB::table('me_workshop_category')->join('me_workshops', 'me_workshops.id', '=', 'me_workshop_category.workshop_id')->where('me_workshops.status', 'approved')->where('me_workshops.paused', false)->whereNull('me_workshops.deleted_at')
                ->selectRaw('me_workshop_category.category_id, count(*) as n')->groupBy('me_workshop_category.category_id')->pluck('n', 'category_id');

            return self::plain(['total' => Workshop::live()->count(), 'cities' => $this->cities(),
                'categories' => Category::where('active', true)->orderBy('position')->orderBy('name')->get()->map(fn ($c) => ['slug' => $c->slug, 'name' => $c->name, 'icon' => $c->icon, 'count' => (int) ($counts[$c->id] ?? 0)]),
                'featured' => $base()->where('featured_until', '>', now())->orderByDesc('featured_until')->limit(6)->get()->map(fn ($w) => MeView::card($w)),
                'best' => $base()->whereNotNull('rating_avg')->orderByDesc('rating_avg')->orderByDesc('rating_count')->limit(6)->get()->map(fn ($w) => MeView::card($w)),
                'recent' => $base()->orderByDesc('approved_at')->orderByDesc('id')->limit(9)->get()->map(fn ($w) => MeView::card($w))]);
        })]);
    }

    /** GET /mecanicos/cidades/{slug} */
    public function city(string $slug): JsonResponse
    {
        $m = Municipality::where('slug', $slug)->first();
        $c = $m ? City::where('municipality_id', $m->id)->where('active', true)->first() : null;
        $n = $m ? Workshop::live()->where('municipality_id', $m->id)->count() : 0;
        if (! $c && ! $n) {
            throw new TrackingException('not_found', 'Cidade sem oficinas no Mecânicos da Quebrada.', 404);
        }

        return response()->json(['data' => ['slug' => $m->slug, 'name' => $m->name, 'uf' => $m->uf, 'intro' => $c?->intro, 'count' => $n, 'center' => $m->center_lat !== null ? [(float) $m->center_lat, (float) $m->center_lng] : null,
            'neighborhoods' => $this->neighborhoodsOf($m->id)]]);
    }

    private function neighborhoodsOf(int $municipalityId): array
    {
        return Workshop::live()->where('municipality_id', $municipalityId)->whereNotNull('neighborhood')->selectRaw('neighborhood, count(*) as n')->groupBy('neighborhood')->orderBy('neighborhood')->get()
            ->map(fn ($x) => ['name' => $x->neighborhood, 'count' => (int) $x->n])->all();
    }

    /** GET /mecanicos/bairros?municipality_id= — sugestões do cadastro (lista oficial e bairros já usados). */
    public function neighborhoods(Request $r): JsonResponse
    {
        $id = (int) $r->validate(['municipality_id' => ['required', 'integer']])['municipality_id'];

        return response()->json(['data' => Neighborhood::where('municipality_id', $id)->pluck('name')->merge(array_column($this->neighborhoodsOf($id), 'name'))->unique()->sort(SORT_LOCALE_STRING)->values()]);
    }

    // ------------------------------------------------------------------ busca e mapa

    private function filters(Request $r): array
    {
        return $r->validate(['q' => ['nullable', 'string', 'max:80'], 'categoria' => ['nullable', 'string', 'max:60'], 'cidade' => ['nullable', 'string', 'max:140'], 'uf' => ['nullable', 'alpha', 'size:2'], 'bairro' => ['nullable', 'string', 'max:120'],
            'cep' => ['nullable', 'regex:/^\d{5}-?\d{3}$/'], 'nota' => ['nullable', 'numeric', 'between:1,5'], 'nota_google' => ['nullable', 'numeric', 'between:1,5'], 'verificadas' => ['nullable', 'boolean'], 'agenda' => ['nullable', 'boolean'], 'abertas' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'required_with:lng', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'required_with:lat', 'numeric', 'between:-75,-28'], 'raio' => ['nullable', 'numeric', 'between:1,100'],
            'ordem' => ['nullable', 'in:perto,nota,google,popular,recentes'], 'page' => ['nullable', 'integer', 'between:1,500']]);
    }

    private function filtered(array $f): Builder
    {
        $q = Workshop::live();
        if (! empty($f['q'])) {
            $t = '%'.addcslashes(trim($f['q']), '%_').'%';
            $q->where(fn ($w) => $w->whereLikeText('me_workshops.name', $t)->orWhereLikeText('me_workshops.neighborhood', $t)
                ->orWhereIn('me_workshops.municipality_id', Municipality::query()->whereLikeText('name', $t)->select('id'))
                ->orWhereHas('categories', fn ($c) => $c->whereLikeText('me_categories.name', $t))
                ->orWhereIn('me_workshops.id', Service::query()->where('active', true)->where('hidden', false)->where(fn ($s) => $s->whereLikeText('name', $t)->orWhereLikeText('description', $t))->select('workshop_id')));
        }
        empty($f['categoria']) || $q->whereHas('categories', fn ($c) => $c->where('me_categories.slug', $f['categoria']));
        empty($f['cidade']) || $q->whereIn('municipality_id', Municipality::where('slug', $f['cidade'])->select('id'));
        empty($f['uf']) || $q->whereIn('municipality_id', Municipality::where('uf', strtoupper($f['uf']))->select('id'));
        empty($f['bairro']) || $q->where('neighborhood', $f['bairro']);
        empty($f['nota']) || $q->where('rating_avg', '>=', (int) round($f['nota'] * 100));
        empty($f['verificadas']) || $q->where('google_state', 'verified');
        empty($f['agenda']) || $q->where('booking_enabled', true);
        if (! empty($f['cep'])) {
            // Mesmo setor do CEP (5 primeiros números); sem oficina ali, a região (3 primeiros)
            $zip = (string) preg_replace('/\D/', '', $f['cep']);
            $near = substr($zip, 0, 5).'%';
            $q->where('zip', 'like', (clone $q)->where('zip', 'like', $near)->exists() ? $near : substr($zip, 0, 3).'%');
        }

        return $q;
    }

    /**
     * GET /mecanicos/oficinas — a posição de quem busca vem arredondada do navegador, serve só para calcular a distância
     * nesta resposta e não é guardada. Nota do Google é consultada na hora e nunca gravada.
     */
    public function search(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $page = (int) ($f['page'] ?? 1);
        $near = isset($f['lat'], $f['lng']) ? [(float) $f['lat'], (float) $f['lng']] : null;
        $sort = $f['ordem'] ?? ($near ? 'perto' : 'destaque');
        $google = $this->places->ratingsEnabled() && ($sort === 'google' || ! empty($f['nota_google']));
        $q = $this->filtered($f)->with(MeView::CARD_WITH);
        match ($sort) {
            'nota' => $q->orderByDescNullsLast('rating_avg')->orderByDesc('rating_count'),
            'popular' => $q->orderByRaw('(select coalesce(sum(m.views + m.whatsapp + m.calls), 0) from me_metrics m where m.workshop_id = me_workshops.id and m.day >= ?) desc', [now()->subDays(30)->format('Y-m-d')]),
            'destaque' => $q->orderByRaw('CASE WHEN featured_until > ? THEN 0 ELSE 1 END', [now()->toDateTimeString()])->orderByDesc('approved_at'),
            default => $q->orderByDesc('approved_at'),
        };
        $q->orderByDesc('me_workshops.id');

        if (! $near && ! $google && empty($f['abertas'])) {
            $p = $q->paginate(self::PER_PAGE, page: $page);

            return response()->json(['data' => collect($p->items())->map(fn ($w) => MeView::card($w)), 'meta' => ['total' => $p->total(), 'page' => $page, 'last' => $p->lastPage()]]);
        }
        if ($near) {
            $km = (float) ($f['raio'] ?? 30);
            $dLat = $km / 111;
            $dLng = $km / (111 * max(0.2, cos(deg2rad($near[0]))));
            $q->whereBetween('lat', [$near[0] - $dLat, $near[0] + $dLat])->whereBetween('lng', [$near[1] - $dLng, $near[1] + $dLng]);
        }
        $list = $q->limit(2000)->get()->map(fn (Workshop $w) => ['w' => $w, 'km' => $near ? BtCatalog::km($near[0], $near[1], $w->lat, $w->lng) : null]);
        $near && $list = $list->filter(fn ($x) => $x['km'] <= $km);
        empty($f['abertas']) || $list = $list->filter(fn ($x) => MeView::openStatus($x['w'])['open'] ?? false);
        $near && in_array($sort, ['perto', 'google'], true) && $list = $list->sortBy('km');
        $meta = [];
        $marks = [];
        if ($google) {
            $list = $list->filter(fn ($x) => $x['w']->google_place_id)->take(self::GOOGLE_CANDIDATES);
            $marks = $this->places->ratings($list->mapWithKeys(fn ($x) => [$x['w']->id => $x['w']->google_place_id])->all());
            $list = $list->filter(fn ($x) => ($marks[$x['w']->id]['rating'] ?? 0) >= (float) ($f['nota_google'] ?? 0.1));
            $sort === 'google' && $list = $list->sortByDesc(fn ($x) => [$marks[$x['w']->id]['rating'], $marks[$x['w']->id]['count']]);
            $meta = ['google_limit' => self::GOOGLE_CANDIDATES];
        }
        $rows = $list->values()->forPage($page, self::PER_PAGE)->map(fn ($x) => MeView::card($x['w'], $x['km']) + (isset($marks[$x['w']->id]) ? ['google' => $marks[$x['w']->id]] : []));

        return response()->json(['data' => $rows->values(), 'meta' => $meta + ['total' => $list->count(), 'page' => $page, 'last' => max(1, (int) ceil($list->count() / self::PER_PAGE))]]);
    }

    /** GET /mecanicos/mapa — todas as oficinas aprovadas (mesmos filtros da busca, menos os do Google). */
    public function map(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $q = $this->filtered($f)->whereNotNull('lat');
        $total = (clone $q)->count();
        $rows = $q->with(MeView::CARD_WITH)->orderByDesc('approved_at')->limit(2000)->get()->map(fn (Workshop $w) => MeView::card($w));
        empty($f['abertas']) || $rows = $rows->filter(fn ($x) => $x['open']['open'] ?? false)->values();

        return response()->json(['data' => $rows, 'meta' => ['total' => $total, 'shown' => $rows->count()]]);
    }

    // ------------------------------------------------------------------ página da oficina

    public function show(string $slug): JsonResponse
    {
        $w = $this->workshop($slug);

        return response()->json(['data' => MeView::full($w, $this->bookings->bookable($w))]);
    }

    /** GET /mecanicos/oficinas/{slug}/avaliacoes — só avaliações feitas no Da Quebrada. */
    public function reviews(Request $r, string $slug): JsonResponse
    {
        $w = $this->workshop($slug);
        $page = (int) ($r->validate(['page' => ['nullable', 'integer', 'between:1,500']])['page'] ?? 1);
        $q = Review::where('workshop_id', $w->id)->where('status', 'visible');
        $avg = (clone $q)->selectRaw('avg(service_score) as service, avg(quality_score) as quality, avg(deadline_score) as deadline, avg(organization_score) as organization, avg(value_score) as value')->toBase()->first();
        $p = $q->with('user:id,name')->orderByDesc('created_at')->orderByDesc('id')->paginate(10, page: $page);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => MeView::review($x, $r->user('sanctum')?->id)), 'meta' => ['total' => $p->total(), 'page' => $page, 'last' => $p->lastPage(), 'average' => $w->rating_avg === null ? null : round($w->rating_avg / 100, 1),
            'criteria' => $w->rating_count ? array_map(fn ($v) => round((float) $v, 1), (array) $avg) : null]]);
    }

    /** GET /mecanicos/oficinas/{slug}/google — nota atual, direto do Google. Sem dado, o site mostra só o botão para o perfil. */
    public function google(string $slug): JsonResponse
    {
        $w = $this->workshop($slug);

        return response()->json(['data' => $w->google_place_id ? ($this->places->ratings([$w->id => $w->google_place_id])[$w->id] ?? null) : null])->header('Cache-Control', 'no-store');
    }

    /** POST /mecanicos/oficinas/{slug}/toque — conta visita, ligação, compartilhamento ou vídeo aberto (só a soma do dia). */
    public function touch(Request $r, string $slug): JsonResponse
    {
        $d = $r->validate(['what' => ['required', Rule::in(['views', 'calls', 'shares', 'videos'])], 'video' => ['nullable', 'integer']]);
        $this->metrics->bump($this->workshop($slug), $d['what'], $r->ip(), $r->userAgent(), (string) ($d['video'] ?? ''));

        return response()->json(['ok' => true]);
    }

    /** GET /mecanicos/oficinas/{slug}/ir/{alvo} — conta o toque e leva ao WhatsApp, ao Google Maps, ao site ou à rede social. */
    public function go(Request $r, string $slug, string $target): RedirectResponse
    {
        $w = $this->workshop($slug);
        $dest = rawurlencode($w->lat !== null ? "{$w->lat},{$w->lng}" : MeView::address($w));
        $name = rawurlencode($w->name.', '.MeView::address($w));
        $url = match ($target) {
            'whatsapp' => $w->whatsapp ? "https://wa.me/55{$w->whatsapp}?text=".rawurlencode($w->whatsapp_message ?: MeCatalog::WHATSAPP_MESSAGE) : null,
            'rota' => "https://www.google.com/maps/dir/?api=1&destination={$dest}".($w->google_place_id ? "&destination_place_id={$w->google_place_id}" : ''),
            'google' => $w->google_place_id ? "https://www.google.com/maps/search/?api=1&query={$name}&query_place_id={$w->google_place_id}" : ($w->google_url ?: "https://www.google.com/maps/search/?api=1&query={$dest}"),
            'site' => $w->website,
            'instagram' => $w->instagram ? "https://www.instagram.com/{$w->instagram}/" : null,
            'facebook' => $w->facebook,
            'youtube' => $w->youtube,
            default => null,
        };
        if (! $url) {
            return redirect()->away(MeView::site("/oficina/{$w->slug}"));
        }
        $this->metrics->bump($w, ['whatsapp' => 'whatsapp', 'rota' => 'maps', 'google' => 'maps', 'site' => 'site'][$target] ?? 'social', $r->ip(), $r->userAgent());

        return redirect()->away($url)->header('Cache-Control', 'no-store')->header('X-Robots-Tag', 'noindex');
    }

    // ------------------------------------------------------------------ prévia de link e SEO

    private function siteInfo(): array
    {
        return ['name' => 'Mecânicos da Quebrada', 'tagline' => 'Mecânicos da Quebrada: oficina de confiança perto de você', 'url' => MeView::site(),
            'desc' => 'Ache oficinas mecânicas no mapa, veja fotos, serviços e avaliações, fale no WhatsApp e agende online.'];
    }

    private static function e(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function image(?Workshop $w): array
    {
        $ph = $w?->photos->firstWhere('hidden', false);
        $img = $ph ? OgCoverImage::from(BtMedia::diskName(), WorkshopService::ogSource($ph), WorkshopService::OG_FOLDER) : null;

        return $img ? ['image' => $img['url'], 'image_type' => $img['type'], 'image_width' => $img['width'], 'image_height' => $img['height'], 'image_alt' => $w->name] : [];
    }

    /** GET /mecanicos/og/oficina/{slug} — página para robôs: Open Graph, Schema.org e o conteúdo em texto. */
    public function ogWorkshop(string $slug): Response
    {
        $w = $this->workshop($slug);
        $city = $w->municipality ? "{$w->municipality->name}/{$w->municipality->uf}" : '';
        $kind = $w->mainCategory?->name ?? 'Oficina mecânica';
        $url = MeView::site("/oficina/{$w->slug}");
        $body = '<h1>'.self::e($w->name).'</h1><p>'.self::e($w->categories->pluck('name')->join(', ')).'</p><p>'.nl2br(self::e($w->about)).'</p><p>'.self::e(MeView::address($w)).'</p>';
        if (($s = $w->services->where('active', true)->where('hidden', false))->isNotEmpty()) {
            $body .= '<h2>Serviços</h2><ul>'.$s->map(fn ($x) => '<li>'.self::e($x->name.($x->description ? ": {$x->description}" : '')).'</li>')->implode('').'</ul>';
        }
        foreach (Review::with('user:id,name')->where('workshop_id', $w->id)->where('status', 'visible')->whereNotNull('comment')->orderByDesc('id')->limit(10)->get() as $x) {
            $body .= '<blockquote>'.self::e($x->comment).'</blockquote>';
        }

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "{$w->name} · {$city}", 'page_title' => "{$w->name}: {$kind} em {$city} | Mecânicos da Quebrada",
            'description' => $w->about ? mb_substr((string) preg_replace('/\s+/', ' ', $w->about), 0, 200) : "{$kind} em {$city}. Veja serviços, fotos, horário, avaliações e agende.", 'url' => $url, 'jsonld' => self::schema($w, $url), 'body' => $body] + $this->image($w));
    }

    /** Schema.org da oficina. aggregateRating usa só avaliações do próprio site, nunca as do Google. */
    public static function schema(Workshop $w, string $url): array
    {
        $hours = [];
        foreach (array_combine(Slots::DAYS, ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday']) as $k => $name) {
            foreach ($w->hours[$k] ?? [] as [$a, $b]) {
                $hours[] = ['@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $name, 'opens' => $a, 'closes' => $b === '24:00' ? '23:59' : $b];
            }
        }

        return array_filter(['@context' => 'https://schema.org', '@type' => 'AutoRepair', '@id' => $url, 'url' => $url, 'name' => $w->name, 'description' => $w->about, 'image' => MeView::card($w)['cover'], 'telephone' => $w->phone ? "+55{$w->phone}" : null,
            'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => implode(', ', array_filter([$w->address, $w->address_number, $w->neighborhood])), 'addressLocality' => $w->municipality?->name, 'addressRegion' => $w->municipality?->uf, 'postalCode' => $w->zip, 'addressCountry' => 'BR']),
            'geo' => $w->lat !== null ? ['@type' => 'GeoCoordinates', 'latitude' => $w->lat, 'longitude' => $w->lng] : null, 'openingHoursSpecification' => $hours ?: null,
            'aggregateRating' => $w->rating_count ? ['@type' => 'AggregateRating', 'ratingValue' => round($w->rating_avg / 100, 1), 'reviewCount' => $w->rating_count, 'bestRating' => 5, 'worstRating' => 1] : null,
            'sameAs' => array_values(array_filter([$w->website, $w->instagram ? "https://www.instagram.com/{$w->instagram}/" : null, $w->facebook, $w->youtube])) ?: null]);
    }

    private function listBody(string $title, ?string $intro, $list): string
    {
        return '<h1>'.self::e($title).'</h1><p>'.self::e($intro).'</p><ul>'.$list->map(fn ($w) => '<li><a href="'.self::e(MeView::site("/oficina/{$w->slug}")).'">'.self::e($w->name).'</a> '.self::e(implode(', ', array_filter([$w->mainCategory?->name, $w->neighborhood, $w->municipality?->name]))).'</li>')->implode('').'</ul>';
    }

    /** GET /mecanicos/og/cidade/{slug} */
    public function ogCity(string $slug): Response
    {
        $c = $this->city($slug)->getData(true)['data'];
        $list = Workshop::live()->with(MeView::CARD_WITH)->whereIn('municipality_id', Municipality::where('slug', $slug)->select('id'))->orderBy('name')->limit(200)->get();
        $full = "{$c['name']}/{$c['uf']}";

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "Oficinas mecânicas em {$full}", 'page_title' => "Oficinas mecânicas em {$full}: mapa, avaliações e agendamento | Mecânicos da Quebrada",
            'description' => $c['intro'] ?: "Mecânicos e oficinas em {$c['name']}: endereço, serviços, fotos, avaliações, WhatsApp e agendamento online.", 'url' => MeView::site("/oficinas/{$slug}"),
            'body' => $this->listBody("Oficinas mecânicas em {$full}", $c['intro'], $list)] + $this->image($list->first(fn ($w) => $w->photos->firstWhere('hidden', false))));
    }

    /** GET /mecanicos/og/especialidade/{slug} */
    public function ogCategory(string $slug): Response
    {
        $c = Category::where('slug', $slug)->where('active', true)->first() ?? throw new TrackingException('not_found', 'Especialidade não encontrada.', 404);
        $list = Workshop::live()->with(MeView::CARD_WITH)->whereHas('categories', fn ($q) => $q->where('me_categories.id', $c->id))->orderBy('name')->limit(200)->get();

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "{$c->name}: oficinas perto de você", 'page_title' => "{$c->name}: oficinas com avaliação e agendamento | Mecânicos da Quebrada",
            'description' => "Oficinas que fazem {$c->name}: veja no mapa, compare avaliações, fale no WhatsApp e agende.", 'url' => MeView::site("/especialidade/{$c->slug}"), 'body' => $this->listBody($c->name, null, $list)]
            + $this->image($list->first(fn ($w) => $w->photos->firstWhere('hidden', false))));
    }

    /** GET /mecanicos/sitemap.xml — servido em mecanicos.daquebrada.app.br/sitemap.xml pelo Nginx. */
    public function sitemap(): Response
    {
        $xml = Cache::remember('me:sitemap', 900, function () {
            $u = fn (string $path, ?string $mod = null) => '<url><loc>'.htmlspecialchars(MeView::site($path), ENT_XML1).'</loc>'.($mod ? "<lastmod>{$mod}</lastmod>" : '').'</url>';
            $out = $u('/').$u('/oficinas').$u('/cadastrar').$u('/privacidade');
            foreach ($this->cities() as $c) {
                $out .= $u("/oficinas/{$c['slug']}");
            }
            foreach (Category::where('active', true)->orderBy('position')->pluck('slug') as $s) {
                $out .= $u("/especialidade/{$s}");
            }
            foreach (Workshop::live()->orderByDesc('approved_at')->limit(45000)->get(['slug', 'updated_at']) as $w) {
                $out .= $u("/oficina/{$w->slug}", $w->updated_at?->format('Y-m-d'));
            }

            return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$out.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }
}
