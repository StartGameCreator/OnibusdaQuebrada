<?php

namespace App\Http\Controllers\Api\V1\RealEstate;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyReport;
use App\Domains\RealEstate\Services\LeadService;
use App\Domains\RealEstate\Services\SearchService;
use App\Domains\RealEstate\Support\Catalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Portal Imóveis da Quebrada — rotas públicas. */
class PropertyPublicController extends Controller
{
    public function __construct(private readonly SearchService $search, private readonly LeadService $leads) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('imoveis:catalog', 600, fn () => [
            'purposes' => Catalog::PURPOSES,
            'types' => Catalog::TYPES,
            'amenities' => Catalog::AMENITIES,
            'report_reasons' => Catalog::REPORT_REASONS,
            'advertiser_kinds' => Catalog::ADVERTISER_KINDS,
            'municipalities' => Municipality::where('is_active', true)->orderByDesc('is_federal_district')->orderBy('name')->get(['id', 'name', 'uf', 'center_lat', 'center_lng']),
            'regions' => AdministrativeRegion::where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality_id']),
        ])]);
    }

    public function home(): JsonResponse
    {
        return response()->json(['data' => $this->search->home()]);
    }

    private function filters(Request $r): array
    {
        $d = $r->validate([
            'purpose' => ['nullable', Rule::in(array_keys(Catalog::PURPOSES))],
            'types' => ['nullable', 'array'], 'types.*' => [Rule::in(array_keys(Catalog::TYPES))],
            'municipality_id' => ['nullable', 'integer'], 'region_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:80'],
            'price_min' => ['nullable', 'integer', 'min:0'], 'price_max' => ['nullable', 'integer', 'min:0'],
            'area_min' => ['nullable', 'integer', 'min:0'], 'area_max' => ['nullable', 'integer', 'min:0'],
            'bedrooms' => ['nullable', 'integer', 'min:0', 'max:10'], 'bathrooms' => ['nullable', 'integer', 'min:0', 'max:10'], 'parking' => ['nullable', 'integer', 'min:0', 'max:10'],
            'furnished' => ['nullable', 'boolean'], 'pets' => ['nullable', 'boolean'], 'financing' => ['nullable', 'boolean'], 'with_photos' => ['nullable', 'boolean'],
            'amenities' => ['nullable', 'array'], 'amenities.*' => [Rule::in(array_keys(Catalog::AMENITIES))],
            'bbox' => ['nullable', 'string', 'regex:/^-?\d+(\.\d+)?(,-?\d+(\.\d+)?){3}$/'],
            'sort' => ['nullable', Rule::in(SearchService::SORTS)],
        ]);
        if (isset($d['bbox'])) {
            $d['bbox'] = explode(',', $d['bbox']);
        }

        return $d;
    }

    /** GET /imoveis/search */
    public function index(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $page = $this->search->search($f, (int) $r->query('per_page', 24));

        return response()->json([
            'data' => collect($page->items())->map->card()->values(),
            'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'facets' => $this->search->facets($f)],
        ]);
    }

    /** GET /imoveis/map */
    public function map(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->search->points($this->filters($r))]);
    }

    /** GET /imoveis/{id} */
    public function show(Request $r, int $id): JsonResponse
    {
        $p = Property::published()->with(['photos', 'municipality:id,name,uf', 'region:id,name', 'advertiser'])->find($id);
        if (! $p) {
            $closed = Property::whereKey($id)->whereIn('status', ['closed', 'expired', 'paused'])->first(['id', 'status', 'closed_reason', 'purpose', 'municipality_id']);
            abort_unless($closed, 404, 'Anúncio não encontrado.');

            return response()->json(['error' => 'unavailable', 'message' => $closed->closed_reason === 'sold' ? 'Este imóvel foi vendido.' : ($closed->closed_reason === 'rented' ? 'Este imóvel foi alugado.' : 'Este anúncio não está mais no ar.'),
                'similar' => $this->similar($closed)], 410);
        }
        $this->leads->view($p, (string) $r->ip(), $r->user('sanctum')?->id);

        return response()->json(['data' => [
            ...$p->card(),
            'description' => $p->description,
            'iptu_cents' => $p->iptu_cents,
            'land_area_m2' => $p->land_area_m2,
            'furnished' => $p->furnished, 'pets' => $p->pets, 'accepts_financing' => $p->accepts_financing,
            'amenities' => collect($p->amenities ?? [])->map(fn ($a) => ['key' => $a, 'label' => Catalog::AMENITIES[$a] ?? $a])->values(),
            'address' => $p->show_exact_location ? trim(implode(', ', array_filter([$p->street.($p->number ? ', '.$p->number : ''), $p->neighborhood]))) : $p->neighborhood,
            'photos' => $p->photos->where('status', 'ready')->sortBy(fn ($ph) => $ph->id === $p->cover_photo_id ? -1 : $ph->position)->map->toApiArray()->values(),
            'advertiser' => $p->advertiser?->publicCard(),
            'views' => $p->views,
            'updated_at' => $p->updated_at?->toIso8601String(),
            'similar' => $this->similar($p),
            'favorite' => ($u = $r->user('sanctum')) ? DB::table('property_favorites')->where('user_id', $u->id)->where('property_id', $p->id)->exists() : false,
        ]]);
    }

    private function similar(Property $p): array
    {
        return Property::published()->where('id', '!=', $p->id)->where('purpose', $p->purpose)->where('municipality_id', $p->municipality_id)
            ->whereNotNull('cover_photo_id')->with(['photos', 'municipality:id,name,uf', 'region:id,name'])->latest('published_at')->limit(6)->get()->map->card()->all();
    }

    /** POST /imoveis/{id}/leads */
    public function lead(Request $r, int $id): JsonResponse
    {
        $d = $r->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['nullable', 'email', 'max:120', 'required_without:phone'],
            'phone' => ['nullable', 'string', 'max:20', 'required_without:email'],
            'message' => ['required', 'string', 'min:5', 'max:2000'],
            'website' => ['nullable', 'max:0'],                        // armadilha para robôs
            'accept_privacy' => ['accepted'],
        ]);
        $this->leads->create(Property::findOrFail($id), $d, $r->user('sanctum')?->id, (string) $r->ip());

        return response()->json(['data' => ['ok' => true]], 201);
    }

    /** POST /imoveis/{id}/whatsapp — devolve o link (o telefone não aparece na página) */
    public function whatsapp(Request $r, int $id): JsonResponse
    {
        $url = $this->leads->whatsapp(Property::with('advertiser')->findOrFail($id), $r->user('sanctum')?->id);
        abort_unless($url, 404, 'Este anunciante não recebe contato por WhatsApp.');

        return response()->json(['data' => ['url' => $url]]);
    }

    /** POST /imoveis/{id}/report */
    public function report(Request $r, int $id): Response
    {
        $d = $r->validate(['reason' => ['required', Rule::in(array_keys(Catalog::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        PropertyReport::create(['property_id' => Property::findOrFail($id)->id, 'user_id' => $r->user('sanctum')?->id, ...$d]);

        return response()->noContent();
    }

    /** GET /imoveis/og/{id} — Open Graph para robôs de redes sociais (mesmo padrão do portal de notícias) */
    public function og(int $id): Response
    {
        $p = Property::published()->with(['photos', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        $site = rtrim((string) config('onibus.realestate_frontend_url'), '/');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        if (! $p) {
            $title = 'Imóveis da Quebrada';
            $desc = 'Casas, apartamentos e lotes para comprar e alugar no DF e Entorno.';
            $img = $site.'/og-image.png';
            $url = $site;
        } else {
            $c = $p->card();
            $price = 'R$ '.number_format($p->price_cents / 100, 0, ',', '.').($p->purpose === 'rent' ? '/mês' : '');
            $title = "{$p->title} · {$price}";
            $desc = trim(implode(' · ', array_filter([$c['type_label'], $p->bedrooms ? "{$p->bedrooms} quartos" : null, $p->area_m2 ? "{$p->area_m2} m²" : null, $c['neighborhood'] ?? $c['region'], $c['municipality']])));
            $img = $p->cover()?->toApiArray()['url'] ?? $site.'/og-image.png';
            $url = $site.$c['url_path'];
        }
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$e($title).'</title>'
            .'<meta name="description" content="'.$e($desc).'"><link rel="canonical" href="'.$e($url).'">'
            .'<meta property="og:type" content="website"><meta property="og:site_name" content="Imóveis da Quebrada"><meta property="og:locale" content="pt_BR">'
            .'<meta property="og:title" content="'.$e($title).'"><meta property="og:description" content="'.$e($desc).'"><meta property="og:url" content="'.$e($url).'">'
            .'<meta property="og:image" content="'.$e($img).'"><meta property="og:image:alt" content="'.$e($title).'">'
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="'.$e($title).'"><meta name="twitter:description" content="'.$e($desc).'"><meta name="twitter:image" content="'.$e($img).'">'
            .'</head><body><a href="'.$e($url).'">'.$e($title).'</a></body></html>';

        return response($html, $p ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }
}
