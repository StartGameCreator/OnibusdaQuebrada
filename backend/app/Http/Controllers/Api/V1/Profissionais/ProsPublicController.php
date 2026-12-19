<?php

namespace App\Http\Controllers\Api\V1\Profissionais;

use App\Domains\Culture\Og\OgCardRenderer;
use App\Domains\Geolocation\Models\State;
use App\Domains\Pros\Models\ProAvailability;
use App\Domains\Pros\Models\ProCategory;
use App\Domains\Pros\Models\ProMedia;
use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Models\ProReview;
use App\Domains\Pros\Models\ProService;
use App\Domains\Pros\Models\ProSponsorship;
use App\Domains\Pros\Services\ProOnlineMapService;
use App\Domains\Pros\Services\ProOrderService;
use App\Domains\Pros\Services\ProResumeService;
use App\Domains\Pros\Services\ProReviewService;
use App\Domains\Pros\Services\ProSearchService;
use App\Domains\Pros\Support\ProCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** Profissionais da Quebrada — parte pública: catálogo, início, busca, perfil, avaliações e agenda. */
class ProsPublicController extends Controller
{
    public function __construct(private readonly ProSearchService $search) {}

    /** GET /profissionais/catalog */
    public function catalog(): JsonResponse
    {
        $data = Cache::remember('pros:catalog', 600, function () {
            $areas = ProCategory::whereNull('parent_id')->where('is_active', true)->with(['children' => fn ($q) => $q->where('is_active', true)])->orderBy('sort')->get();
            $counts = DB::table('pro_profile_category')->join('pro_profiles', 'pro_profiles.id', '=', 'pro_profile_category.pro_profile_id')->where('pro_profiles.status', 'active')
                ->select('pro_category_id', DB::raw('count(*) as n'))->groupBy('pro_category_id')->pluck('n', 'pro_category_id');

            return [
                'areas' => $areas->map(fn ($a) => [...$a->card(), 'questions' => $a->questions ?? [], 'pros' => (int) $a->children->sum(fn ($c) => $counts[$c->id] ?? 0),
                    'children' => $a->children->map(fn ($c) => [...$c->card(), 'pros' => (int) ($counts[$c->id] ?? 0)])->values()])->values(),
                'socials' => collect(ProCatalog::SOCIALS)->map(fn ($s) => $s[0]), 'councils' => ProCatalog::COUNCILS, 'urgency' => ProCatalog::URGENCY, 'units' => ProCatalog::UNITS, 'quote_price_types' => ProCatalog::QUOTE_PRICE_TYPES,
                'criteria' => ProCatalog::CRITERIA, 'report_reasons' => ProCatalog::REPORT_REASONS,
                'ufs' => State::orderBy('name')->get(['uf', 'name', 'ibge_code', 'region_name'])->map(fn ($s) => ['uf' => $s->uf, 'name' => $s->name, 'ibge_code' => $s->ibge_code, 'region' => $s->region_name])->values(),
            ];
        });

        return response()->json(['data' => $data])->header('Cache-Control', 'public, max-age=300');
    }

    /** GET /profissionais/home?municipality_id= */
    public function home(Request $r): JsonResponse
    {
        $mid = $r->integer('municipality_id') ?: null;
        $data = Cache::remember('pros:home:'.($mid ?? 0), 300, function () use ($mid) {
            $f = $mid ? ['municipality_id' => $mid] : [];
            $featured = $this->search->search($f, 1, 8)['data'];
            $reviews = ProReview::with(['client:id,name', 'order:id,title', 'order.profile.avatar', 'order.profile.mainCategory', 'order.profile.municipality:id,name,uf'])
                ->where('status', 'visible')->where('rating', '>=', 4)->whereNotNull('comment')->latest('id')->limit(6)->get()
                ->filter(fn ($v) => $v->order?->profile?->status === 'active')
                ->map(fn ($v) => [...$v->card(), 'pro' => $v->order->profile->card()])->values();
            $services = ProService::with(['profile.avatar', 'profile.mainCategory', 'profile.municipality:id,name,uf', 'category'])->where('is_active', true)
                ->whereHas('profile', fn ($p) => $p->where('status', 'active')->when($mid, fn ($w) => $w->where('municipality_id', $mid)))
                ->inRandomOrder()->limit(8)->get()->map(fn ($s) => [...$s->card(), 'pro' => $s->profile->card()])->values();

            return [
                'featured' => $featured, 'reviews' => $reviews, 'services' => $services,
                'stats' => ['pros' => ProProfile::active()->count(), 'verified' => ProProfile::active()->where('document_status', 'verified')->count(),
                    'reviews' => ProReview::where('status', 'visible')->count(), 'jobs' => (int) ProProfile::sum('jobs_done'),
                    'requests_month' => DB::table('pro_requests')->where('created_at', '>=', now()->subDays(30))->count()],
            ];
        });

        return response()->json(['data' => $data]);
    }

    private function filters(Request $r): array
    {
        return $r->validate([
            'category' => ['nullable', 'string', 'max:60'], 'municipality_id' => ['nullable', 'integer'], 'region_id' => ['nullable', 'integer'], 'uf' => ['nullable', 'string', 'size:2'],
            'q' => ['nullable', 'string', 'max:80'], 'verified' => ['nullable', 'boolean'], 'min_rating' => ['nullable', 'numeric', 'between:1,5'], 'has_prices' => ['nullable', 'boolean'],
            'bookable' => ['nullable', 'boolean'], 'remote' => ['nullable', 'boolean'], 'available' => ['nullable', 'boolean'], 'sort' => ['nullable', Rule::in(['relevance', 'distance', 'rating', 'reviews', 'jobs', 'recent'])], 'lat' => ['nullable', 'numeric', 'between:-34,5.5', 'required_with:lng'], 'lng' => ['nullable', 'numeric', 'between:-74.2,-28.6', 'required_with:lat'], 'page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);
    }

    /** GET /profissionais/search */
    public function searchPros(Request $r): JsonResponse
    {
        $f = $this->filters($r);
        $cat = ! empty($f['category']) ? ProCategory::with(['parent', 'children' => fn ($q) => $q->where('is_active', true)])->where('slug', $f['category'])->first() : null;
        $res = $this->search->search($f, (int) ($f['page'] ?? 1));

        return response()->json([...$res, 'category' => $cat ? [...$cat->card(), 'parent' => $cat->parent?->card(), 'questions' => $cat->questions ?? $cat->parent?->questions ?? [],
            'children' => $cat->children->map->card()->values(), 'council_label' => $cat->council ? (ProCatalog::COUNCILS[$cat->council] ?? $cat->council) : null] : null]);
    }

    private function profileOr404(string $slug): ProProfile
    {
        $p = ProProfile::with([...ProSearchService::WITH, 'cover', 'categories.parent', 'user:id,status,created_at'])->where('slug', $slug)->first();
        abort_if(! $p || $p->status === 'suspended' || $p->user?->status !== 'active', 404);

        return $p;
    }

    /** GET /profissionais/p/{slug} */
    public function profile(Request $r, string $slug, ProReviewService $reviews): JsonResponse
    {
        $p = $this->profileOr404($slug);
        $viewer = $r->user('sanctum');
        if ($p->status === 'paused' && $viewer?->id !== $p->user_id) {
            abort(404);
        }
        if (Cache::add("pros:view:{$p->id}:".sha1((string) $r->ip()), 1, 21600)) {
            $p->increment('views');
        }
        $portfolio = ProMedia::where('owner_type', 'profile')->where('owner_id', $p->id)->where('role', 'portfolio')->where('status', 'ready')->orderBy('position')->get()->map->toApiArray()->values();
        $week = ProAvailability::where('pro_profile_id', $p->id)->orderBy('weekday')->orderBy('start_time')->get()
            ->map(fn ($a) => ['weekday' => $a->weekday, 'start' => substr($a->start_time, 0, 5), 'end' => substr($a->end_time, 0, 5)])->values();
        $sponsor = $r->query('src') === 'sponsored' ? ProSponsorship::running()->where('pro_profile_id', $p->id)->first() : null;
        $sponsor?->increment('clicks');

        return response()->json(['data' => [
            ...$p->card(),
            'bio' => $p->bio, 'cover' => $p->cover?->status === 'ready' ? $p->cover->toApiArray() : null, 'status' => $p->status,
            'categories' => $p->categories->map(fn ($c) => [...$c->card(), 'area' => $c->parent?->name, 'needs_license' => (bool) ($c->council ?? $c->parent?->council)])->values(),
            'service_radius_km' => $p->service_radius_km, 'region_id' => $p->administrative_region_id, 'municipality_id' => $p->municipality_id,
            'services' => $p->services()->where('is_active', true)->with('category')->get()->map->card()->values(),
            'portfolio' => $portfolio, 'availability' => $week,
            'licenses' => $p->licenses->whereIn('status', ['verified', 'pending'])->map->card()->values(),
            'document' => ['verified' => $p->verified(), 'type' => $p->verified() ? $p->document_type : null],
            'reviews_summary' => $reviews->summary($p),
            'latest_reviews' => ProReview::with(['client:id,name', 'order:id,title'])->where('pro_profile_id', $p->id)->where('status', 'visible')->latest('id')->limit(5)->get()->map->card()->values(),
            'member_since' => $p->created_at?->toDateString(), 'last_active_at' => $p->last_active_at?->toIso8601String(), 'views' => $p->views,
            'whatsapp_available' => (bool) $p->whatsapp, 'socials' => $p->socialLinks(), 'user_id' => $p->user_id,
            'resume' => app(ProResumeService::class)->forProfile($p),
            'favorite' => $viewer ? DB::table('pro_favorites')->where('user_id', $viewer->id)->where('pro_profile_id', $p->id)->exists() : false,
            'mine' => $viewer?->id === $p->user_id,
            'share' => ['url' => rtrim((string) config('onibus.profissionais_frontend_url'), '/')."/p/{$p->slug}", 'text' => "{$p->name} · ".($p->mainCategory?->name ?? 'Profissional').' no Profissionais da Quebrada'],
        ]]);
    }

    /** GET /profissionais/p/{slug}/reviews?page= */
    public function reviews(string $slug, Request $r): JsonResponse
    {
        $p = $this->profileOr404($slug);
        $page = ProReview::with(['client:id,name', 'order:id,title'])->where('pro_profile_id', $p->id)->where('status', 'visible')->latest('id')->paginate(10);

        return response()->json(['data' => collect($page->items())->map->card()->values(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** GET /profissionais/p/{slug}/slots?service_id= */
    public function slots(string $slug, Request $r, ProOrderService $orders): JsonResponse
    {
        $p = $this->profileOr404($slug);
        $s = ProService::where('pro_profile_id', $p->id)->where('is_active', true)->findOrFail($r->integer('service_id'));

        return response()->json(['data' => $orders->slots($p, $s), 'meta' => ['duration_minutes' => $s->duration_minutes, 'timezone' => config('onibus.pros.timezone')]]);
    }

    /**
     * GET /profissionais/p/{slug}/whatsapp — botão do perfil: leva direto à conversa no WhatsApp (wa.me) com a
     * mensagem pronta. O número não fica no HTML da página (menos captura por robôs); cada clique é contado.
     */
    public function whatsapp(Request $r, string $slug): RedirectResponse
    {
        $p = $this->profileOr404($slug);
        abort_unless($p->whatsapp && $p->status === 'active', 404);
        if (Cache::add("pros:wa:{$p->id}:".sha1((string) $r->ip()), 1, 3600)) {
            $p->increment('whatsapp_clicks');
        }
        $text = rawurlencode("Olá, {$p->name}! Vi seu perfil no Profissionais da Quebrada e queria um orçamento.");

        return redirect()->away("https://wa.me/{$p->whatsapp}?text={$text}");
    }

    /** GET /profissionais/og/{slug} — prévia para WhatsApp/Facebook (cartão JPEG 1200×630). */
    public function og(string $slug): Response
    {
        $site = rtrim((string) config('onibus.profissionais_frontend_url'), '/');
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $p = ProProfile::with(ProSearchService::WITH)->where('slug', $slug)->where('status', 'active')->first();
        $img = ['url' => $site.'/og-image.png', 'type' => 'image/png', 'w' => 1200, 'h' => 630];
        if ($p) {
            try {
                $disk = Storage::disk(config('onibus.realestate.photo_disk'));
                $chips = array_values(array_filter([$p->rating_count ? number_format($p->rating_avg, 1, ',', '').' ★ ('.$p->rating_count.')' : null, $p->jobs_done ? "{$p->jobs_done} serviços feitos" : null,
                    $p->licenses->where('status', 'verified')->pluck('council')->unique()->map(fn ($c) => "{$c} conferido")->first()]));
                $d = ['name' => $p->name, 'kicker' => $p->mainCategory?->name, 'subtitle' => $p->headline, 'location' => trim(($p->region?->name ? $p->region->name.' · ' : '').($p->municipality ? "{$p->municipality->name} - {$p->municipality->uf}" : '')),
                    'chips' => $chips, 'highlight' => $p->verified() ? 'Documento conferido' : null, 'verified' => $p->verified(), 'host' => (string) parse_url($site, PHP_URL_HOST), 'path' => "/p/{$p->slug}", 'brand' => 'Profissionais da Quebrada'];
                $key = substr(sha1(json_encode([$d, $p->avatar?->uuid, 'v1'])), 0, 12);
                $path = "profissionais/og/profile-{$p->id}-{$key}.jpg";
                if (! $disk->exists($path)) {
                    $bytes = $p->avatar?->status === 'ready' ? $disk->get($p->avatar->path((int) collect($p->avatar->widths)->filter(fn ($w) => $w >= 400)->min() ?: (int) collect($p->avatar->widths)->max())) : null;
                    $jpg = (new OgCardRenderer((string) config('onibus.cultura.og_font_dir', resource_path('fonts'))))->profile($d, $bytes);
                    foreach ($disk->files('profissionais/og') as $old) {
                        if (str_starts_with(basename($old), "profile-{$p->id}-")) {
                            $disk->delete($old);
                        }
                    }
                    $disk->put($path, $jpg, ['visibility' => 'public', 'ContentType' => 'image/jpeg', 'CacheControl' => 'public, max-age=31536000, immutable']);
                }
                $img = ['url' => $disk->url($path), 'type' => 'image/jpeg', 'w' => 1200, 'h' => 630];
            } catch (Throwable $ex) {
                Log::warning('pros.og_failed', ['profile' => $p->id, 'error' => $ex->getMessage()]);
            }
        }
        $title = $p ? Str::limit("{$p->name} · ".($p->mainCategory?->name ?? 'Profissional'), 70) : 'Profissionais da Quebrada';
        $desc = $p ? Str::limit(trim(($p->headline ? rtrim($p->headline, '. ').'. ' : '').($p->municipality ? "Atende em {$p->municipality->name} - {$p->municipality->uf} e região. " : '').($p->rating_count ? number_format($p->rating_avg, 1, ',', '')." de 5 em {$p->rating_count} avaliações de quem contratou. " : '').'Peça orçamento grátis.'), 155)
            : 'Encontre profissionais perto de você: peça orçamento grátis, compare propostas e contrate com avaliações de quem já contratou.';
        $url = $p ? "{$site}/p/{$p->slug}" : $site;
        $tags = ['og:locale' => 'pt_BR', 'og:site_name' => 'Profissionais da Quebrada', 'og:type' => $p ? 'profile' : 'website', 'og:title' => $title, 'og:description' => $desc, 'og:url' => $url,
            'og:image' => $img['url'], 'og:image:secure_url' => $img['url'], 'og:image:type' => $img['type'], 'og:image:width' => $img['w'], 'og:image:height' => $img['h'], 'og:image:alt' => $title];
        $meta = collect($tags)->map(fn ($v, $k) => "<meta property=\"{$e($k)}\" content=\"{$e($v)}\">")->implode("\n")
            ."\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n<meta name=\"twitter:image\" content=\"{$e($img['url'])}\">";
        if ($app = config('onibus.cultura.facebook_app_id')) {
            $meta .= "\n<meta property=\"fb:app_id\" content=\"{$e($app)}\">";
        }
        $html = "<!doctype html><html lang=\"pt-BR\"><head><meta charset=\"utf-8\"><title>{$e($title)}</title><meta name=\"description\" content=\"{$e($desc)}\"><link rel=\"canonical\" href=\"{$e($url)}\">\n{$meta}\n</head><body><h1>{$e($title)}</h1><p>{$e($desc)}</p><a href=\"{$e($url)}\">Abrir</a></body></html>";

        return response($html, $p ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }

    /**
     * GET /profissionais/online — mapa de quem está "Disponível agora". Filtros da busca (área/serviço, UF,
     * município IBGE, texto, verificados) + "perto de mim" (near_lat/near_lng/radius_km) ou área visível (bbox).
     * Posição pública arredondada em ~1 km; a distância é calculada com o ponto real.
     */
    public function online(Request $r, ProOnlineMapService $map): JsonResponse
    {
        $f = $r->validate([
            'category' => ['nullable', 'string', 'max:80'], 'uf' => ['nullable', 'string', 'size:2'], 'municipality_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:80'], 'verified' => ['nullable', 'boolean'],
            'near_lat' => ['nullable', 'numeric', 'between:-34,6', 'required_with:near_lng'], 'near_lng' => ['nullable', 'numeric', 'between:-74,-28', 'required_with:near_lat'],
            'radius_km' => ['nullable', 'integer', 'between:1,80'], 'bbox' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'string', 'regex:/^(online|busy|offline)(,(online|busy|offline)){0,2}$/'],
        ]);
        $want = array_unique(explode(',', $f['status'] ?? 'online,busy'));
        $live = array_intersect($want, ['online', 'busy']) ? $map->online($f)->filter(fn ($p) => in_array($p->presence(), $want, true)) : collect();
        $off = in_array('offline', $want, true) ? $map->offline($f) : collect();
        // Ordem da lista: online, em atendimento, off-line (cada grupo por distância quando há ponto de busca)
        $rank = ['online' => 0, 'busy' => 1, 'offline' => 2];
        $rows = $live->concat($off)->values()->sortBy(fn ($p) => [$rank[$p->presence()], $p->getAttribute('distance_km') ?? 0])->values();
        $counts = ['online' => 0, 'busy' => 0, 'offline' => 0];
        foreach ($rows as $p) {
            $counts[$p->presence()]++;
        }

        return response()->json(['data' => $rows->map(fn ($p) => $map->publicPoint($p))->values(), 'meta' => [
            'count' => $rows->count(), 'counts' => $counts, 'refresh_seconds' => 30, 'max' => ProOnlineMapService::MAX_POINTS, 'offline_max' => 300,
        ]]);
    }

    /**
     * GET /profissionais/by-place?uf=&municipality_id=&category=&q=&verified=&presence=&page=
     * Busca por estado ou cidade (IBGE) com a lista em blocos: online, em atendimento e off-line.
     */
    public function byPlace(Request $r): JsonResponse
    {
        $f = $r->validate([
            'uf' => ['nullable', 'string', 'size:2', 'required_without:municipality_id'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'category' => ['nullable', 'string', 'max:80'], 'q' => ['nullable', 'string', 'max:80'], 'verified' => ['nullable', 'boolean'],
            'presence' => ['nullable', Rule::in(['online', 'busy', 'offline'])], 'page' => ['nullable', 'integer', 'min:1', 'max:200'],
        ]);

        return response()->json($this->search->byPresence($f, (int) ($f['page'] ?? 1)));
    }

    /** GET /profissionais/p/{slug}/timeline?page=&filter=all|platform|career|credentials — linha do tempo pública. */
    public function timeline(Request $r, string $slug, ProResumeService $resume): JsonResponse
    {
        $p = $this->profileOr404($slug);
        abort_if($p->status === 'paused' && $r->user('sanctum')?->id !== $p->user_id, 404);
        $d = $r->validate(['page' => ['nullable', 'integer', 'min:1', 'max:200'], 'filter' => ['nullable', Rule::in(['all', 'platform', 'career', 'credentials'])]]);

        return response()->json($resume->timeline($p, (int) ($d['page'] ?? 1), 25, false, $d['filter'] ?? 'all'));
    }
}
