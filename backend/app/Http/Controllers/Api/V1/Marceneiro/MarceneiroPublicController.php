<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Plan;
use App\Domains\Marcenaria\Models\Portfolio;
use App\Domains\Marcenaria\Models\Review;
use App\Domains\Marcenaria\Models\Specialty;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\MarketplaceSearch;
use App\Domains\Marcenaria\Services\PlatformSettings;
use App\Domains\Marcenaria\Services\VisitService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Marceneiros da Quebrada — rotas públicas (marketplace e vitrines). */
class MarceneiroPublicController extends Controller
{
    /** GET /marceneiro/catalog */
    public function catalog(PlatformSettings $settings): JsonResponse
    {
        // a chave de publicidade de fornecedor fica fora do cache: muda na hora em que a equipe liga/desliga
        return response()->json(['data' => ['supplier_ads_enabled' => $settings->bool('supplier_ads_enabled', false)] + Cache::remember('mc:catalog', 600, fn () => [
            'kinds' => McCatalog::WORKSHOP_KINDS, 'furniture' => McCatalog::FURNITURE, 'budget_ranges' => McCatalog::BUDGET_RANGES,
            'service_units' => McCatalog::SERVICE_UNITS, 'member_roles' => McCatalog::MEMBER_ROLES, 'lead_status' => McCatalog::LEAD_STATUS,
            'project_status' => McCatalog::PROJECT_STATUS, 'supplier_kinds' => McCatalog::SUPPLIER_KINDS,
            'specialties' => Specialty::orderBy('position')->get(['id', 'slug', 'name', 'icon', 'position']),
            'plans' => Plan::where('active', true)->orderBy('position')->get(['slug', 'name', 'description', 'price_cents', 'interval', 'features']),
        ])]);
    }

    /** GET /marceneiro/busca?q&uf&municipality_id&neighborhood&specialty[]&kind&min_rating&max_price_cents&available&lat&lng&radius_km&sort&page */
    public function search(Request $r, MarketplaceSearch $search): JsonResponse
    {
        $f = $r->validate([
            'q' => ['nullable', 'string', 'max:80'], 'uf' => ['nullable', 'string', 'size:2'], 'municipality_id' => ['nullable', 'integer'], 'neighborhood' => ['nullable', 'string', 'max:80'],
            'specialty' => ['nullable', 'array', 'max:6'], 'specialty.*' => ['string', 'max:40'], 'kind' => ['nullable', 'string', 'max:20'],
            'min_rating' => ['nullable', 'numeric', 'between:0,5'], 'max_price_cents' => ['nullable', 'integer', 'min:0'], 'available' => ['nullable', 'boolean'],
            'lat' => ['nullable', 'numeric', 'between:-34.5,5.6'], 'lng' => ['nullable', 'numeric', 'between:-74.5,-28'], 'radius_km' => ['nullable', 'integer', 'between:1,200'],
            'sort' => ['nullable', 'in:relevance,distance,rating,price,recent'], 'page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return response()->json($search->search($f, (int) ($f['page'] ?? 1)));
    }

    /** GET /marceneiro/destaques — vitrines em destaque e mais bem avaliadas (página inicial) */
    public function highlights(): JsonResponse
    {
        $data = Cache::remember('mc:highlights', 120, function () {
            $base = Workshop::public()->with(['municipality', 'specialties', 'logo', 'cover']);

            return [
                'featured' => (clone $base)->where('featured_until', '>', now())->inRandomOrder()->limit(8)->get()->map->card(),
                'top' => (clone $base)->where('rating_count', '>', 0)->orderByDesc('rating_avg')->orderByDesc('rating_count')->limit(8)->get()->map->card(),
                'recent' => (clone $base)->orderByDesc('id')->limit(8)->get()->map->card(),
                'counts' => ['workshops' => Workshop::public()->count()],
            ];
        });

        return response()->json(['data' => $data]);
    }

    /** GET /marceneiro/profissionais/{slug} — vitrine */
    public function show(string $slug): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->with(['municipality', 'specialties', 'logo', 'cover', 'offerings' => fn ($q) => $q->where('active', true)->orderBy('position')])->firstOrFail();
        Workshop::whereKey($w->id)->increment('views');
        $cities = $w->service_municipalities ? Municipality::whereIn('id', $w->service_municipalities)->get(['id', 'name', 'uf']) : collect();

        return response()->json(['data' => $w->card() + [
            'about' => $w->about, 'public_email' => $w->public_email, 'website' => $w->website, 'instagram' => $w->instagram,
            'service_radius_km' => $w->service_radius_km, 'service_cities' => $cities, 'warranty_policy' => $w->warranty_policy, 'payment_terms' => $w->payment_terms,
            'legal_name' => $w->legal_name, 'document_type' => $w->document_type, 'document_masked' => $w->document_masked,
            'has_whatsapp' => (bool) $w->whatsapp, 'since' => $w->created_at?->format('Y'),
            'offerings' => $w->offerings->map(fn ($o) => $o->only(['id', 'name', 'description', 'price_from_cents', 'unit'])),
            'portfolio_categories' => Portfolio::where('workshop_id', $w->id)->where('status', 'published')->selectRaw('category, count(*) as n')->groupBy('category')->pluck('n', 'category'),
            'has_availability' => $w->availability()->exists(),
            'checkout' => ['enabled' => false, 'note' => 'Pagamento pelo site chega na fase de comercialização. Por enquanto, combine pela conversa.'],
        ]]);
    }

    /** GET /marceneiro/profissionais/{slug}/portfolio?category= */
    public function portfolio(Request $r, string $slug): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $items = Portfolio::where('workshop_id', $w->id)->where('status', 'published')->when($r->query('category'), fn ($q, $c) => $q->where('category', $c))
            ->with('media')->orderByDesc('featured')->orderBy('position')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $items->map->toApiArray()]);
    }

    /** GET /marceneiro/profissionais/{slug}/avaliacoes */
    public function reviews(string $slug): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $p = Review::where('workshop_id', $w->id)->where('status', 'published')->with('customer:id,name')->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map->toApiArray(), 'meta' => ['page' => $p->currentPage(), 'last' => $p->lastPage(), 'total' => $p->total(),
            'rating' => $w->rating_avg, 'count' => $w->rating_count, 'note' => 'Só clientes com pedido concluído pela plataforma podem avaliar.']]);
    }

    /** GET /marceneiro/profissionais/{slug}/horarios — horários livres para visita técnica */
    public function slots(string $slug, VisitService $visits): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();

        return response()->json(['data' => $visits->slots($w)]);
    }

    /** Sobras à venda anunciadas pela marcenaria (ADR-076, seção 36): só medidas, material e preço — nunca custo. */
    public function offcuts(string $slug): JsonResponse
    {
        $w = Workshop::public()->where('slug', $slug)->firstOrFail();
        $list = Offcut::where('workshop_id', $w->id)->where('status', 'available')->where('marketplace_listed', true)->whereNotNull('price_cents')
            ->with('material:id,name')->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $list->map(fn ($o) => ['id' => $o->id, 'code' => $o->code, 'material' => $o->material?->name, 'length_mm' => $o->length_mm, 'width_mm' => $o->width_mm,
            'thickness_mm' => $o->thickness_mm, 'condition' => $o->condition, 'price_cents' => (int) $o->price_cents])]);
    }
}
