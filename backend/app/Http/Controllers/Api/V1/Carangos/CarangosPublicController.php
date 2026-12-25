<?php

namespace App\Http\Controllers\Api\V1\Carangos;

use App\Domains\Carangos\Models\CarAdvertiser;
use App\Domains\Carangos\Models\CarBrand;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Models\CarReport;
use App\Domains\Carangos\Services\CarLeadService;
use App\Domains\Carangos\Services\CarListingService;
use App\Domains\Carangos\Services\CarSearchService;
use App\Domains\Carangos\Services\FipeClient;
use App\Domains\Carangos\Support\CarCatalog;
use App\Domains\Carangos\Support\EventCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Carangos da Quebrada — rotas públicas (carangos.daquebrada.app.br). */
class CarangosPublicController extends Controller
{
    public function __construct(
        private readonly CarSearchService $search,
        private readonly CarLeadService $leads,
        private readonly CarListingService $listings,
        private readonly FipeClient $fipe,
    ) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('carangos:catalog', 600, fn () => [
            'types' => CarCatalog::TYPES, 'conditions' => CarCatalog::CONDITIONS, 'fuels' => CarCatalog::FUELS, 'transmissions' => CarCatalog::TRANSMISSIONS,
            'bodies' => CarCatalog::BODIES, 'colors' => CarCatalog::COLORS, 'features' => CarCatalog::FEATURES, 'history' => CarCatalog::HISTORY,
            'history_warnings' => CarCatalog::HISTORY_WARNINGS, 'report_reasons' => CarCatalog::REPORT_REASONS, 'advertiser_kinds' => CarCatalog::ADVERTISER_KINDS,
            'brands' => CarBrand::where('is_active', true)->orderByDesc('popular')->orderBy('name')->get(['id', 'slug', 'name', 'types', 'popular']),
            'municipalities' => Municipality::where('is_active', true)->orderByDesc('is_federal_district')->orderBy('name')->get(['id', 'name', 'uf', 'center_lat', 'center_lng']),
            'regions' => AdministrativeRegion::where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality_id']),
            'fipe_enabled' => $this->fipe->enabled(),
            'min_photos' => (int) config('onibus.carangos.min_photos'),
            'event_kinds' => EventCatalog::KINDS, 'event_themes' => EventCatalog::THEMES, 'event_when' => EventCatalog::WHEN, 'event_report_reasons' => EventCatalog::REPORT_REASONS,
        ])]);
    }

    public function home(): JsonResponse
    {
        return response()->json(['data' => $this->search->home()]);
    }

    private function filters(Request $r): array
    {
        return $r->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'type' => ['nullable', Rule::in(array_keys(CarCatalog::TYPES))],
            'condition' => ['nullable', Rule::in(array_keys(CarCatalog::CONDITIONS))],
            'brand' => ['nullable', 'string', 'max:40'], 'model' => ['nullable', 'string', 'max:60'],
            'year_min' => ['nullable', 'integer', 'min:1900', 'max:2100'], 'year_max' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'price_min' => ['nullable', 'integer', 'min:0'], 'price_max' => ['nullable', 'integer', 'min:0'], 'km_max' => ['nullable', 'integer', 'min:0'],
            'fuel' => ['nullable', 'array'], 'fuel.*' => [Rule::in(array_keys(CarCatalog::FUELS))],
            'transmission' => ['nullable', 'array'], 'transmission.*' => [Rule::in(array_keys(CarCatalog::TRANSMISSIONS))],
            'body' => ['nullable', 'array'], 'body.*' => ['string', 'max:12'],
            'color' => ['nullable', 'array'], 'color.*' => [Rule::in(array_keys(CarCatalog::COLORS))],
            'feature' => ['nullable', 'array', 'max:6'], 'feature.*' => [Rule::in(array_keys(CarCatalog::FEATURES))],
            'municipality_id' => ['nullable', 'integer'], 'region_id' => ['nullable', 'integer'],
            'trade' => ['nullable', 'boolean'], 'financing' => ['nullable', 'boolean'], 'dealer' => ['nullable', Rule::in(['yes', 'no'])],
            'seller' => ['nullable', 'integer'],
            'sort' => ['nullable', Rule::in(CarSearchService::SORTS)],
        ]);
    }

    /** GET /carangos/search */
    public function index(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $page = $this->search->search($f, (int) $r->query('per_page', 24));

        return response()->json([
            'data' => collect($page->items())->map->card()->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'facets' => $this->search->facets($f)],
        ]);
    }

    /**
     * GET /carangos/models?brand=fiat&type=car — modelos da marca para escolher na lista.
     * `data`: só os já anunciados. `models`: todos, com o número de anúncios. Com `versions=1`
     * (formulário do anúncio), `catalog`: os modelos da FIPE com as versões.
     */
    public function models(Request $r): JsonResponse
    {
        $d = $r->validate(['brand' => ['required', 'string', 'max:40'], 'type' => ['nullable', Rule::in(array_keys(CarCatalog::TYPES))], 'versions' => ['nullable', 'boolean']]);
        $type = $d['type'] ?? null;
        $brand = CarBrand::where('slug', $d['brand'])->where('is_active', true)->first();
        $catalog = $brand ? $this->fipe->catalog($brand, $type) : [];

        return response()->json([
            'data' => (object) $this->search->models($d['brand'], $type),
            'models' => $this->search->modelOptions($catalog, $d['brand'], $type),
            ...($r->boolean('versions') ? ['catalog' => $catalog] : []),
        ]);
    }

    /** GET /carangos/compare?ids=1,2,3 */
    public function compare(Request $r): JsonResponse
    {
        $d = $r->validate(['ids' => ['required', 'string', 'regex:/^\d+(,\d+){0,2}$/']]);
        $ids = array_map('intval', explode(',', $d['ids']));
        $rows = CarListing::whereIn('id', $ids)->whereIn('status', ['published', 'sold'])->with(CarSearchService::WITH)->get()->keyBy('id');

        return response()->json(['data' => collect($ids)->map(fn ($id) => isset($rows[$id]) ? $this->detail($rows[$id], false) : null)->filter()->values()]);
    }

    private function detail(CarListing $l, bool $full = true): array
    {
        $fipe = $full ? $this->fipe->forListing($l) : null;

        return [
            ...$l->card(),
            ...($fipe ? ['fipe_price_cents' => $fipe['price_cents'], 'fipe_month' => $fipe['reference_month']] : []),
            'status' => $l->status,
            'body' => $l->body, 'body_label' => CarCatalog::BODIES[$l->type][$l->body] ?? null,
            'color' => $l->color, 'color_label' => CarCatalog::COLORS[$l->color] ?? null,
            'doors' => $l->doors, 'engine_cc' => $l->engine_cc, 'plate_final' => $l->plate_final,
            'features' => collect($l->features ?? [])->map(fn ($k) => ['key' => $k, 'label' => CarCatalog::FEATURES[$k] ?? $k])->values(),
            'history' => collect($l->history ?? [])->map(fn ($k) => ['key' => $k, 'label' => CarCatalog::HISTORY[$k] ?? $k, 'warning' => in_array($k, CarCatalog::HISTORY_WARNINGS, true)])->values(),
            ...($full ? [
                'description' => $l->description,
                'photos' => $l->photos->where('status', 'ready')->sortBy(fn ($ph) => $ph->id === $l->cover_photo_id ? -1 : $ph->position)->map->toApiArray()->values(),
                'point' => $l->publicPoint(),
                'advertiser' => $l->advertiser?->publicCard(),
                'meeting_points' => $this->listings->meetingPoints($l),
                'fipe' => $fipe,
                'views' => $l->views,
                'updated_at' => $l->updated_at?->toIso8601String(),
            ] : []),
        ];
    }

    /** GET /carangos/{id} */
    public function show(Request $r, int $id): JsonResponse
    {
        $l = CarListing::published()->with(CarSearchService::WITH)->find($id);
        $u = $r->user('sanctum');
        if (! $l) {
            $old = CarListing::whereKey($id)->whereIn('status', ['sold', 'expired', 'paused'])->first(['id', 'status', 'type', 'car_brand_id', 'municipality_id']);
            abort_unless($old, 404, 'Anúncio não encontrado.');

            return response()->json(['error' => 'unavailable', 'message' => $old->status === 'sold' ? 'Este veículo foi vendido.' : 'Este anúncio não está mais no ar.', 'similar' => $this->similar($old)], 410);
        }
        $this->leads->view($l, (string) $r->ip(), $u?->id);

        return response()->json(['data' => [
            ...$this->detail($l),
            'similar' => $this->similar($l),
            'mine' => $u?->id === $l->user_id,
            'favorite' => $u ? DB::table('car_favorites')->where('user_id', $u->id)->where('car_listing_id', $l->id)->exists() : false,
        ]]);
    }

    private function similar(CarListing $l): array
    {
        return CarListing::published()->where('id', '!=', $l->id)->where('type', $l->type)->where('car_brand_id', $l->car_brand_id)
            ->whereNotNull('cover_photo_id')->with(CarSearchService::WITH)->latest('published_at')->limit(8)->get()->map->card()->all();
    }

    /** GET /carangos/dealers/{userId} — página da revenda (só revenda com CNPJ conferido) */
    public function dealer(int $userId): JsonResponse
    {
        $a = CarAdvertiser::with('municipality:id,name')->whereNull('suspended_at')->find($userId);
        abort_unless($a && $a->verifiedDealer(), 404, 'Revenda não encontrada.');

        return response()->json(['data' => [...$a->publicCard(), 'stock' => CarListing::published()->where('user_id', $userId)->count()]]);
    }

    /** POST /carangos/{id}/leads */
    public function lead(Request $r, int $id): JsonResponse
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['nullable', 'email', 'max:120', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:20', 'required_without:email'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'offer_cents' => ['nullable', 'integer', 'min:10000'],
            'trade_vehicle' => ['nullable', 'string', 'max:120'],
            'wants_financing' => ['nullable', 'boolean'],
            'website' => ['nullable', 'max:0'],                        // armadilha para robôs
            'accept_privacy' => ['accepted'],
        ]);
        $this->leads->create(CarListing::findOrFail($id), $d, $r->user('sanctum')?->id, (string) $r->ip());

        return response()->json(['data' => ['ok' => true]], 201);
    }

    /** POST /carangos/{id}/whatsapp — devolve o link (o telefone não aparece na página) */
    public function whatsapp(Request $r, int $id): JsonResponse
    {
        $url = $this->leads->whatsapp(CarListing::with('advertiser')->findOrFail($id), $r->user('sanctum')?->id, (string) $r->ip());
        abort_unless($url, 404, 'Este anunciante não recebe contato por WhatsApp.');

        return response()->json(['data' => ['url' => $url]]);
    }

    /** POST /carangos/{id}/report */
    public function report(Request $r, int $id): Response
    {
        $d = $r->validate(['reason' => ['required', Rule::in(array_keys(CarCatalog::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        CarReport::create(['car_listing_id' => CarListing::findOrFail($id)->id, 'user_id' => $r->user('sanctum')?->id, ...$d]);

        return response()->noContent();
    }

    // Tabela FIPE (serviço de terceiros; 503 se estiver desligada ou sem resposta)

    public function fipeBrands(string $type): JsonResponse
    {
        return response()->json(['data' => $this->fipe->brands($type)]);
    }

    public function fipeModels(string $type, string $brand): JsonResponse
    {
        return response()->json(['data' => $this->fipe->models($type, $brand)]);
    }

    public function fipeYears(string $type, string $brand, string $model): JsonResponse
    {
        return response()->json(['data' => $this->fipe->years($type, $brand, $model)]);
    }

    public function fipePrice(string $type, string $brand, string $model, string $year): JsonResponse
    {
        return response()->json(['data' => $this->fipe->price($type, $brand, $model, $year)]);
    }

    /** GET /carangos/og/{id} — Open Graph para robôs de redes sociais */
    public function og(int $id): Response
    {
        $l = CarListing::published()->with(['photos', 'brand', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        $site = rtrim((string) config('onibus.carangos_frontend_url'), '/');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        if (! $l) {
            $title = 'Carangos da Quebrada';
            $desc = 'Carros, motos e utilitários de particulares e revendas do DF e Entorno.';
            $img = $site.'/og-image.png';
            $url = $site;
        } else {
            $price = 'R$ '.number_format($l->price_cents / 100, 0, ',', '.');
            $title = "{$l->title} · {$price}";
            $desc = implode(' · ', array_filter(["{$l->year_manufacture}/{$l->year_model}", number_format($l->km, 0, ',', '.').' km', CarCatalog::FUELS[$l->fuel] ?? null, CarCatalog::TRANSMISSIONS[$l->transmission] ?? null, $l->region?->name ?? $l->municipality?->name]));
            // Prévia em JPEG 1200×630 (WebP não aparece no WhatsApp e em parte das redes)
            $cover = $l->cover();
            $jpg = $cover && $cover->widths ? OgCoverImage::from((string) config('onibus.realestate.photo_disk'), $cover->path((int) max($cover->widths)), 'og/carangos') : null;
            $img = $jpg['url'] ?? $site.'/og-image.png';
            $url = $site."/veiculo/{$l->slug}-{$l->id}";
        }
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$e($title).'</title>'
            .'<meta name="description" content="'.$e($desc).'"><link rel="canonical" href="'.$e($url).'">'
            .'<meta property="og:type" content="website"><meta property="og:site_name" content="Carangos da Quebrada"><meta property="og:locale" content="pt_BR">'
            .'<meta property="og:title" content="'.$e($title).'"><meta property="og:description" content="'.$e($desc).'"><meta property="og:url" content="'.$e($url).'">'
            .'<meta property="og:image" content="'.$e($img).'"><meta property="og:image:alt" content="'.$e($title).'">'
            .(! empty($jpg) ? '<meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">' : '')
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="'.$e($title).'"><meta name="twitter:description" content="'.$e($desc).'"><meta name="twitter:image" content="'.$e($img).'">'
            .'</head><body><a href="'.$e($url).'">'.$e($title).'</a></body></html>';

        return response($html, $l ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }
}
