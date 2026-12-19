<?php

namespace App\Http\Controllers\Api\V1\Gambiras;

use App\Domains\Gambiras\Models\GambiraCategory;
use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraProfile;
use App\Domains\Gambiras\Models\GambiraReport;
use App\Domains\Gambiras\Services\GambiraListingService;
use App\Domains\Gambiras\Services\GambiraSearchService;
use App\Domains\Gambiras\Support\ListingRules;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Gambiras da Quebrada — rotas públicas. */
class GambirasPublicController extends Controller
{
    public function __construct(private readonly GambiraSearchService $search, private readonly GambiraListingService $listings) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('gambiras:catalog', 600, fn () => [
            'categories' => GambiraCategory::where('is_active', true)->orderBy('sort')->get(['id', 'slug', 'name', 'icon', 'services']),
            'deals' => ListingRules::DEALS, 'conditions' => ListingRules::CONDITIONS, 'delivery' => ListingRules::DELIVERY, 'report_reasons' => ListingRules::REPORT_REASONS,
            'municipalities' => Municipality::where('is_active', true)->orderByDesc('is_federal_district')->orderBy('name')->get(['id', 'name', 'uf', 'center_lat', 'center_lng']),
            'regions' => AdministrativeRegion::where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality_id']),
        ])]);
    }

    public function home(): JsonResponse
    {
        return response()->json(['data' => $this->search->home()]);
    }

    public function index(Request $r): JsonResponse
    {
        $f = $r->validate([
            'q' => ['nullable', 'string', 'max:80'], 'category' => ['nullable', 'string', 'max:40'],
            'deal' => ['nullable', Rule::in(array_keys(ListingRules::DEALS))], 'condition' => ['nullable', 'array'], 'condition.*' => [Rule::in(array_keys(ListingRules::CONDITIONS))],
            'price_min' => ['nullable', 'integer', 'min:0'], 'price_max' => ['nullable', 'integer', 'min:0'],
            'municipality_id' => ['nullable', 'integer'], 'region_id' => ['nullable', 'integer'], 'delivery' => ['nullable', Rule::in(array_keys(ListingRules::DELIVERY))],
            'seller' => ['nullable', 'integer'], 'sort' => ['nullable', Rule::in(GambiraSearchService::SORTS)],
        ]);
        $page = $this->search->search($f);

        return response()->json(['data' => collect($page->items())->map->card()->values(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'facets' => $this->search->facets($f)]]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        $l = GambiraListing::with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name', 'seller.user:id,avatar_url', 'seller.municipality:id,name'])->find($id);
        $viewer = $r->user('sanctum');
        abort_unless($l && ($l->status === 'active' || $l->user_id === $viewer?->id || in_array($l->status, ['sold', 'expired'], true)), 404, 'Anúncio não encontrado.');
        if ($l->status === 'active' && Cache::add('gambira-view:'.$l->id.':'.sha1($r->ip().'|'.$viewer?->id), 1, 21600)) {
            GambiraListing::whereKey($l->id)->increment('views');
        }

        return response()->json(['data' => [
            ...$l->card(),
            'status' => $l->status,
            'description' => $l->description,
            'trade_wishes' => $l->trade_wishes,
            'photos' => $l->photos->where('status', 'ready')->sortBy('position')->map->toApiArray()->values(),
            'point' => $l->approxPoint(),
            'seller' => $l->seller?->card(),
            'meeting_points' => in_array('meet', $l->delivery ?? ['meet'], true) ? $this->listings->meetingPoints($l) : [],
            'views' => $l->views,
            'mine' => $viewer?->id === $l->user_id,
            'favorite' => $viewer ? DB::table('gambira_favorites')->where('user_id', $viewer->id)->where('gambira_listing_id', $l->id)->exists() : false,
            'more_from_seller' => GambiraListing::visible()->where('user_id', $l->user_id)->where('id', '!=', $l->id)->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->latest('bumped_at')->limit(6)->get()->map->card()->values(),
        ]]);
    }

    /** Perfil público do anunciante: selo de confiança, avaliações e anúncios. */
    public function seller(int $userId): JsonResponse
    {
        $p = GambiraProfile::with(['user:id,avatar_url', 'municipality:id,name'])->find($userId);
        abort_unless($p && ! $p->banned_at, 404);
        $reviews = DB::table('gambira_reviews')->join('gambira_profiles', 'gambira_profiles.user_id', '=', 'gambira_reviews.from_user_id')
            ->where('to_user_id', $userId)->orderByDesc('gambira_reviews.created_at')->limit(30)
            ->get(['gambira_reviews.stars', 'gambira_reviews.comment', 'gambira_reviews.created_at', 'gambira_profiles.display_name']);

        return response()->json(['data' => ['profile' => $p->card(), 'reviews' => $reviews]]);
    }

    public function report(Request $r, int $id): Response
    {
        $d = $r->validate(['reason' => ['required', Rule::in(array_keys(ListingRules::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        $l = GambiraListing::findOrFail($id);
        GambiraReport::create(['reporter_id' => $r->user('sanctum')?->id, 'gambira_listing_id' => $l->id, 'reported_user_id' => $l->user_id, ...$d]);

        return response()->noContent();
    }

    /** Open Graph para robôs de redes sociais. */
    public function og(int $id): Response
    {
        $l = GambiraListing::visible()->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        $site = rtrim((string) config('onibus.gambiras_frontend_url'), '/');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        if ($l) {
            $c = $l->card();
            $price = match ($l->deal) {
                'donation' => 'Doação', 'trade' => 'Gambira (troca)', default => $l->price_cents ? 'R$ '.number_format($l->price_cents / 100, 0, ',', '.') : 'A combinar'
            };
            [$title, $desc, $img, $url] = ["{$l->title} · {$price}", trim(implode(' · ', array_filter([$c['condition_label'], $c['category']['name'] ?? null, $c['neighborhood'] ?? $c['region'], $c['municipality']]))), $c['cover']['url'] ?? $site.'/og-image.png', $site.$c['url_path']];
        } else {
            [$title, $desc, $img, $url] = ['Gambiras da Quebrada', 'Compra, vende, troca e desapega no DF e Entorno.', $site.'/og-image.png', $site];
        }
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$e($title).'</title><meta name="description" content="'.$e($desc).'"><link rel="canonical" href="'.$e($url).'">'
            .'<meta property="og:type" content="website"><meta property="og:site_name" content="Gambiras da Quebrada"><meta property="og:locale" content="pt_BR"><meta property="og:title" content="'.$e($title).'">'
            .'<meta property="og:description" content="'.$e($desc).'"><meta property="og:url" content="'.$e($url).'"><meta property="og:image" content="'.$e($img).'">'
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="'.$e($title).'"><meta name="twitter:description" content="'.$e($desc).'"><meta name="twitter:image" content="'.$e($img).'">'
            .'</head><body><a href="'.$e($url).'">'.$e($title).'</a></body></html>';

        return response($html, $l ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }
}
