<?php

namespace App\Http\Controllers\Api\V1\Cultura;

use App\Domains\Culture\Models\CultureGroup;
use App\Domains\Culture\Models\CultureNewsItem;
use App\Domains\Culture\Models\CultureNewsSource;
use App\Domains\Culture\Models\CultureProfile;
use App\Domains\Culture\Models\CultureServicePlan;
use App\Domains\Culture\Models\CultureShow;
use App\Domains\Culture\Og\CultureOgService;
use App\Domains\Culture\Services\CultureResumeService;
use App\Domains\Culture\Services\CultureSocialService;
use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Geolocation\Models\State;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Cultura da Quebrada — rotas públicas (cultura.daquebrada.app.br). */
class CulturaPublicController extends Controller
{
    private const PROFILE_WITH = ['avatar', 'cover', 'links', 'municipality:id,name,uf', 'region:id,name', 'member'];

    public function __construct(private readonly CultureSocialService $social) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('cultura:catalog', 600, fn () => [
            'kinds' => CultureCatalog::KINDS, 'segments' => CultureCatalog::SEGMENTS, 'kind_segment' => CultureCatalog::KIND_SEGMENT, 'performers' => CultureCatalog::PERFORMERS, 'tags' => CultureCatalog::TAGS,
            // Todas as UFs do cadastro (IBGE, via geo:ibge); cidades de cada UF em /geo/states/{uf}/municipalities
            'ufs' => State::orderBy('name')->get(['uf', 'name', 'region_name'])->map(fn ($s) => ['uf' => $s->uf, 'name' => $s->name, 'region' => $s->region_name])->values(),
            'platforms' => collect(CultureCatalog::PLATFORMS)->map(fn ($p) => ['label' => $p[0], 'type' => $p[1]]),
            'event_types' => CultureCatalog::EVENT_TYPES, 'report_reasons' => CultureCatalog::REPORT_REASONS, 'programs' => CultureCatalog::PROGRAMS,
            'areas' => CultureCatalog::AREAS, 'budget_categories' => CultureCatalog::BUDGET_CATEGORIES, 'project_statuses' => CultureCatalog::PROJECT_STATUSES,
            'advisory_stages' => CultureCatalog::ADVISORY_STAGES, 'checklist' => CultureCatalog::CHECKLIST,
            'municipalities' => Municipality::where('is_active', true)->orderByDesc('is_federal_district')->orderBy('name')->get(['id', 'name', 'uf', 'center_lat', 'center_lng']),
            'regions' => AdministrativeRegion::where('is_active', true)->orderBy('name')->get(['id', 'name', 'municipality_id']),
            'min_age' => (int) config('onibus.cultura.min_age'),
        ])]);
    }

    public function home(Request $r): JsonResponse
    {
        $data = Cache::remember('cultura:home', 90, fn () => [
            'featured' => CultureProfile::active()->with(self::PROFILE_WITH)->whereNotNull('avatar_media_id')->orderByDescNullsLast('verified_at')->orderByDesc('followers_count')->limit(12)->get()->map->card()->values(),
            'new_artists' => CultureProfile::active()->with(self::PROFILE_WITH)->latest()->limit(8)->get()->map->card()->values(),
            'shows' => CultureShow::where('status', 'published')->where('starts_at', '>=', now()->subHours(3))->whereHas('profile', fn ($p) => $p->where('status', 'active'))
                ->with(['profile.avatar', 'municipality:id,name,uf', 'region:id,name'])->orderBy('starts_at')->limit(8)->get()->map->card()->values(),
            'groups' => CultureGroup::where('status', 'active')->where('visibility', 'public')->with('avatar')->orderByDesc('members_count')->limit(6)->get()->map(fn ($g) => $g->card())->values(),
            'news' => CultureNewsItem::visible()->with('source.municipality:id,name')->orderByDesc('published_at')->limit(4)->get()->map->card()->values(),
            'counts' => ['artists' => CultureProfile::active()->count(), 'hireable' => CultureProfile::active()->where('available_for_hire', true)->count()],
        ]);

        return response()->json(['data' => [...$data, 'recent_posts' => $this->social->discover($r->user('sanctum')?->id, [], null, 6)]]);
    }

    /**
     * GET /cultura/news?source=&scope=&uf=&segment=&q=&page= — notícias da cultura lidas dos feeds de sites
     * oficiais: título, resumo curto, fonte e link para a íntegra no site de origem.
     */
    public function news(Request $r): JsonResponse
    {
        $f = $r->validate(['source' => ['nullable', 'integer'], 'scope' => ['nullable', Rule::in(array_keys(CultureNewsSource::SCOPES))], 'uf' => ['nullable', 'string', 'size:2', 'alpha'],
            'segment' => ['nullable', Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1']]);
        $p = CultureNewsItem::visible()->with('source.municipality:id,name')
            ->when($f['source'] ?? null, fn ($q, $v) => $q->where('culture_news_source_id', $v))
            ->when($f['scope'] ?? null, fn ($q, $v) => $q->whereHas('source', fn ($s) => $s->where('scope', $v)))
            // Estado: fontes daquele estado (estaduais/municipais) e as federais, que valem para todos
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->whereHas('source', fn ($s) => $s->where(fn ($w) => $w->where('uf', strtoupper($v))->orWhere('scope', 'federal'))))
            ->when($f['segment'] ?? null, fn ($q, $v) => $q->whereHas('source', fn ($s) => $s->where(fn ($w) => $w->where('segment', $v)->orWhereNull('segment'))))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->whereLikeText('title', '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%')->orWhereLikeText('summary', '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%')))
            ->orderByDesc('published_at')->paginate(20);

        return response()->json(['data' => collect($p->items())->map->card()->values(), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last_page' => $p->lastPage()]])
            ->header('Cache-Control', 'public, max-age=120');
    }

    /** GET /cultura/news/sources — fontes ativas (para o filtro e a lista "de onde vêm as notícias"). */
    public function newsSources(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('cultura:news-sources', 300, fn () => CultureNewsSource::where('is_active', true)->with('municipality:id,name')->withCount(['items' => fn ($q) => $q->where('status', 'visible')])
            ->orderBy('name')->get()->map(fn ($s) => [...$s->publicCard(), 'items' => $s->items_count, 'last_success_at' => $s->last_success_at?->toIso8601String()])->values()->all())]);
    }

    /** GET /cultura/news/{item}/go — conta o clique e leva para a matéria no site da fonte. */
    public function newsGo(int $item): RedirectResponse
    {
        $n = CultureNewsItem::visible()->findOrFail($item);
        $n->increment('clicks');

        return redirect()->away($n->url);
    }

    private function artistFilters(Request $r): array
    {
        return $r->validate([
            'q' => ['nullable', 'string', 'max:60'], 'segment' => ['nullable', Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'kind' => ['nullable', Rule::in(array_keys(CultureCatalog::KINDS))],
            'tag' => ['nullable', Rule::in(array_keys(CultureCatalog::TAGS))], 'uf' => ['nullable', 'string', 'size:2', 'alpha'], 'municipality_id' => ['nullable', 'integer'], 'region_id' => ['nullable', 'integer'],
            'hire' => ['nullable', 'boolean'], 'fee_max' => ['nullable', 'integer', 'min:0'], 'platform' => ['nullable', Rule::in(array_keys(CultureCatalog::PLATFORMS))],
            'sort' => ['nullable', Rule::in(['relevance', 'recent', 'fee_asc', 'followers'])],
        ]);
    }

    /** Consulta do catálogo. $skip: filtros ignorados (para as contagens de cada etapa do filtro em cascata). */
    private function artistQuery(array $f, array $skip = []): Builder
    {
        $f = array_diff_key($f, array_flip($skip));
        $q = CultureProfile::active()->whereNotIn('user_id', DB::table('culture_members')->whereNotNull('banned_at')->select('user_id'))
            ->when($f['segment'] ?? null, fn ($q, $v) => $q->whereJsonContains('segments', $v))
            ->when($f['kind'] ?? null, fn ($q, $v) => $q->where(fn ($w) => $w->where('kind', $v)->orWhereJsonContains('occupations', $v)))
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->whereJsonContains('tags', $v))
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->whereIn('municipality_id', Municipality::where('uf', strtoupper($v))->select('id')))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['region_id'] ?? null, fn ($q, $v) => $q->where('administrative_region_id', $v))
            ->when($f['platform'] ?? null, fn ($q, $v) => $q->whereHas('links', fn ($l) => $l->where('platform', $v)))
            ->when(! empty($f['hire']) || isset($f['fee_max']), fn ($q) => $q->where('available_for_hire', true)
                ->where(fn ($w) => $w->whereIn('kind', CultureCatalog::PERFORMERS)->orWhere(function ($o) {
                    foreach (CultureCatalog::PERFORMERS as $k) {
                        $o->orWhereJsonContains('occupations', $k);
                    }
                }))
                ->whereIn('user_id', DB::table('culture_members')->where('age_band', '18+')->select('user_id')))
            ->when($f['fee_max'] ?? null, fn ($q, $v) => $q->whereNotNull('fee_from_cents')->where('fee_from_cents', '<=', (int) $v * 100));
        if (! empty($f['q'])) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%';
            $q->where(fn ($w) => $w->whereLikeText('name', $like)->orWhereLikeText('headline', $like));
        }

        return $q;
    }

    /** GET /cultura/artists — catálogo: segmento › atuação › estado › cidade › região (+ gênero, cachê, plataforma) */
    public function artists(Request $r): JsonResponse
    {
        $f = $this->artistFilters($r);
        $q = $this->artistQuery($f)->with(self::PROFILE_WITH);
        match ($f['sort'] ?? 'relevance') {
            'recent' => $q->latest(),
            'fee_asc' => $q->orderByRaw('fee_from_cents is null')->orderBy('fee_from_cents'),
            'followers' => $q->orderByDesc('followers_count'),
            default => $q->orderByRaw('verified_at is null')->orderByRaw('avatar_media_id is null')->orderByDesc('followers_count')->orderByDesc('id'),
        };
        $page = $q->paginate(24);

        return response()->json(['data' => collect($page->items())->map->card()->values(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /**
     * GET /cultura/artists/facets — quantos perfis em cada opção de cada etapa do filtro, já
     * considerando as outras escolhas (cada etapa ignora o próprio filtro e os que dependem dele).
     */
    public function facets(Request $r): JsonResponse
    {
        $f = $this->artistFilters($r);
        $key = 'cultura:facets:'.md5(json_encode(array_diff_key($f, ['sort' => 1])));

        return response()->json(['data' => Cache::remember($key, 120, function () use ($f) {
            $limit = 50000;
            $segments = [];
            foreach ($this->artistQuery($f, ['segment', 'kind'])->limit($limit)->pluck('segments') as $list) {
                foreach ((array) (is_string($list) ? json_decode($list, true) : $list) as $sg) {
                    $segments[$sg] = ($segments[$sg] ?? 0) + 1;
                }
            }
            $kinds = [];
            foreach ($this->artistQuery($f, ['kind'])->limit($limit)->get(['kind', 'occupations']) as $p) {
                foreach (array_unique([$p->kind, ...($p->occupations ?? [])]) as $k) {
                    $kinds[$k] = ($kinds[$k] ?? 0) + 1;
                }
            }
            $byMuni = $this->artistQuery($f, ['uf', 'municipality_id', 'region_id'])->whereNotNull('municipality_id')
                ->select('municipality_id', DB::raw('count(*) as n'))->groupBy('municipality_id')->pluck('n', 'municipality_id');
            $munis = Municipality::whereIn('id', $byMuni->keys())->get(['id', 'name', 'uf']);
            $ufs = [];
            foreach ($munis as $m) {
                $ufs[$m->uf] = ($ufs[$m->uf] ?? 0) + (int) $byMuni[$m->id];
            }
            $cities = $this->artistQuery($f, ['municipality_id', 'region_id'])->whereNotNull('municipality_id')
                ->select('municipality_id', DB::raw('count(*) as n'))->groupBy('municipality_id')->pluck('n', 'municipality_id');
            $regions = ! empty($f['municipality_id']) ? $this->artistQuery($f, ['region_id'])->whereNotNull('administrative_region_id')
                ->select('administrative_region_id', DB::raw('count(*) as n'))->groupBy('administrative_region_id')->pluck('n', 'administrative_region_id') : collect();
            $cityRows = Municipality::whereIn('id', $cities->keys())->when($f['uf'] ?? null, fn ($q, $v) => $q->where('uf', strtoupper($v)))->orderBy('name')->get(['id', 'name', 'uf']);

            return [
                'segments' => collect($segments)->map(fn ($n, $k) => ['key' => $k, 'label' => CultureCatalog::SEGMENTS[$k] ?? $k, 'count' => $n])->sortByDesc('count')->values(),
                'kinds' => collect($kinds)->map(fn ($n, $k) => ['key' => $k, 'label' => CultureCatalog::KINDS[$k] ?? $k, 'segment' => CultureCatalog::KIND_SEGMENT[$k] ?? null, 'count' => $n])->sortByDesc('count')->values(),
                'ufs' => collect($ufs)->map(fn ($n, $uf) => ['uf' => $uf, 'name' => CultureCatalog::UF_NAMES[$uf] ?? $uf, 'count' => $n])->sortBy('name')->values(),
                'municipalities' => $cityRows->map(fn ($m) => ['id' => $m->id, 'name' => $m->name, 'uf' => $m->uf, 'count' => (int) $cities[$m->id]])->values(),
                'regions' => AdministrativeRegion::whereIn('id', $regions->keys())->orderBy('name')->get(['id', 'name'])->map(fn ($x) => ['id' => $x->id, 'name' => $x->name, 'count' => (int) $regions[$x->id]])->values(),
            ];
        })]);
    }

    /** GET /cultura/artists/{slug} */
    public function artist(Request $r, string $slug, CultureResumeService $resume): JsonResponse
    {
        $p = CultureProfile::with(self::PROFILE_WITH)->where('slug', $slug)->first();
        $viewer = $r->user('sanctum')?->id;
        abort_unless($p && ($p->status === 'active' || $p->user_id === $viewer) && ! $p->member?->banned_at, 404, 'Perfil não encontrado.');
        abort_if($viewer && in_array($p->user_id, $this->social->blockedIds($viewer), true), 404, 'Perfil não encontrado.');
        if (Cache::add('cultura-view:'.$p->id.':'.sha1($r->ip().'|'.$viewer), 1, 6 * 3600)) {
            CultureProfile::whereKey($p->id)->increment('views');
        }
        $links = $p->links->map->toApiArray();

        return response()->json(['data' => [
            ...$p->card(),
            'bio' => $p->bio,
            'members' => $p->members ?? [],
            'since_year' => $p->since_year,
            'fee_notes' => $p->hireable() ? $p->fee_notes : null,
            'links' => $links->values(),
            'featured_player' => $links->first(fn ($l) => $l['featured'] && $l['embed']) ?? $links->first(fn ($l) => $l['embed'] && $l['type'] === 'music') ?? $links->first(fn ($l) => $l['embed']),
            'posts_count' => $p->posts_count,
            ...$resume->forProfile($p),
            'share' => ['url' => rtrim((string) config('onibus.cultura_frontend_url'), '/')."/@{$p->slug}", 'text' => "{$p->name} na Cultura da Quebrada"],
            'shows' => CultureShow::where('culture_profile_id', $p->id)->where('status', '!=', 'hidden')->where('starts_at', '>=', now()->subHours(5))->with(['municipality:id,name,uf', 'region:id,name'])->orderBy('starts_at')->limit(10)->get()->map->card()->values(),
            'following' => $viewer ? DB::table('culture_follows')->where('user_id', $viewer)->where('culture_profile_id', $p->id)->exists() : false,
            'mine' => $viewer === $p->user_id,
            'suspended' => $p->status !== 'active',
        ]]);
    }

    /** GET /cultura/posts?profile_id=&group_id=&kind=&before= — mural/descobrir */
    public function posts(Request $r): JsonResponse
    {
        $f = $r->validate(['profile_id' => ['nullable', 'integer'], 'group_id' => ['nullable', 'integer'], 'kind' => ['nullable', Rule::in(['post', 'work', 'release', 'show'])], 'before' => ['nullable', 'integer']]);
        $viewer = $r->user('sanctum')?->id;
        if (! empty($f['group_id'])) {
            $g = CultureGroup::findOrFail($f['group_id']);
            abort_unless($this->social->canSeeGroup($g, $viewer), 403, 'Grupo fechado: só participantes veem as publicações.');
        }

        return response()->json(['data' => $this->social->discover($viewer, $f, $f['before'] ?? null)]);
    }

    /** GET /cultura/posts/{id} — com comentários */
    public function post(Request $r, int $id): JsonResponse
    {
        $viewer = $r->user('sanctum')?->id;
        $p = $this->social->visiblePosts($viewer)->with(CultureSocialService::POST_WITH)->find($id);
        abort_unless($p, 404, 'Publicação não encontrada.');

        return response()->json(['data' => [...$this->social->serialize(collect([$p]), $viewer)[0], 'comments' => $this->social->comments($p->id, $viewer)]]);
    }

    /** GET /cultura/shows — agenda */
    public function shows(Request $r): JsonResponse
    {
        $f = $r->validate(['municipality_id' => ['nullable', 'integer'], 'uf' => ['nullable', 'string', 'size:2', 'alpha'], 'free' => ['nullable', 'boolean'], 'tag' => ['nullable', Rule::in(array_keys(CultureCatalog::TAGS))], 'segment' => ['nullable', Rule::in(array_keys(CultureCatalog::SEGMENTS))], 'page' => ['nullable', 'integer']]);
        $page = CultureShow::where('status', '!=', 'hidden')->where('starts_at', '>=', now()->subHours(5))
            ->whereHas('profile', fn ($p) => $p->where('status', 'active')->when($f['tag'] ?? null, fn ($q, $v) => $q->whereJsonContains('tags', $v))->when($f['segment'] ?? null, fn ($q, $v) => $q->whereJsonContains('segments', $v)))
            ->when($f['municipality_id'] ?? null, fn ($q, $v) => $q->where('municipality_id', $v))
            ->when($f['uf'] ?? null, fn ($q, $v) => $q->whereIn('municipality_id', Municipality::where('uf', strtoupper($v))->select('id')))->when($f['free'] ?? null, fn ($q) => $q->where('free', true))
            ->with(['profile.avatar', 'municipality:id,name,uf', 'region:id,name'])->orderBy('starts_at')->paginate(24);

        return response()->json(['data' => collect($page->items())->map->card()->values(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    public function show(Request $r, int $id): JsonResponse
    {
        $s = CultureShow::with(['profile.avatar', 'municipality:id,name,uf', 'region:id,name'])->where('status', '!=', 'hidden')->findOrFail($id);
        abort_unless($s->profile?->status === 'active', 404);
        $u = $r->user('sanctum');

        return response()->json(['data' => [...$s->card(), 'going' => $u ? DB::table('culture_show_rsvps')->where('user_id', $u->id)->where('culture_show_id', $s->id)->exists() : false, 'mine' => $u?->id === $s->profile->user_id]]);
    }

    public function groups(Request $r): JsonResponse
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:60'], 'tag' => ['nullable', Rule::in(array_keys(CultureCatalog::TAGS))]]);
        $viewer = $r->user('sanctum')?->id;
        $mine = $viewer ? DB::table('culture_group_members')->where('user_id', $viewer)->get()->keyBy('culture_group_id') : collect();
        $rows = CultureGroup::where('status', 'active')->with('avatar')
            ->when($f['tag'] ?? null, fn ($q, $v) => $q->whereJsonContains('tags', $v))
            ->when($f['q'] ?? null, fn ($q, $v) => $q->whereLikeText('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $v).'%'))
            ->orderByDesc('members_count')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($g) => $g->card($mine[$g->id]->status ?? null, $mine[$g->id]->role ?? null))->values()]);
    }

    public function group(Request $r, string $slug): JsonResponse
    {
        $g = CultureGroup::with('avatar')->where('slug', $slug)->where('status', 'active')->firstOrFail();
        $viewer = $r->user('sanctum')?->id;
        $m = $this->social->membership($g, $viewer);
        $canSee = $this->social->canSeeGroup($g, $viewer);

        return response()->json(['data' => [
            ...$g->card($m?->status, $m?->role), 'rules' => $g->rules, 'can_see_posts' => $canSee,
            'moderators' => DB::table('culture_group_members')->join('culture_members', 'culture_members.user_id', '=', 'culture_group_members.user_id')
                ->where('culture_group_id', $g->id)->whereIn('role', ['owner', 'moderator'])->where('status', 'active')->get(['culture_members.display_name as name', 'role']),
        ]]);
    }

    /** GET /cultura/plans — planos ativos da assessoria (preços do painel) */
    public function plans(): JsonResponse
    {
        return response()->json(['data' => CultureServicePlan::where('is_active', true)->orderBy('sort')->get()->map->toApiArray()->values()]);
    }

    /** GET /cultura/og/{slug} — Open Graph do perfil (Facebook, WhatsApp, LinkedIn, X): cartão JPEG 1200×630 com formação e prêmios. */
    public function og(string $slug, CultureOgService $og): Response
    {
        $p = CultureProfile::active()->with(['avatar', 'cover', 'municipality:id,name,uf', 'region:id,name', 'member'])->where('slug', $slug)->first();
        $site = $og->site();
        if (! $p || $p->member?->banned_at) {
            return $og->html(['title' => 'Cultura da Quebrada', 'description' => 'Rede da cultura independente: bandas, músicos, artesãos e artistas, com agenda, grupos e editais.', 'url' => $site, 'image' => $og->fallbackImage()], 404);
        }
        $card = $og->profileCard($p);
        $n = $card['counts'];
        $bits = array_filter([
            $n['awards'] ? "{$n['awards']} ".($n['awards'] === 1 ? 'prêmio' : 'prêmios') : null,
            $n['grants'] ? "{$n['grants']} ".($n['grants'] === 1 ? 'edital conquistado' : 'editais conquistados') : null,
            ($n['diplomas'] + $n['certificates']) ? ($n['diplomas'] + $n['certificates']).' em formação' : null,
            $n['activities'] ? "{$n['activities']} ".($n['activities'] === 1 ? 'atividade' : 'atividades') : null,
        ]);
        $desc = trim(($p->headline ? rtrim($p->headline, '. ').'. ' : '').($card['location'] ? $card['location'].'. ' : '').($bits ? implode(' · ', $bits).'. ' : '').($p->hireable() ? 'Aceita convites para show.' : ''));

        return $og->html([
            'title' => "{$p->name} · ".($p->card()['kind_label'] ?? 'Cultura'),
            'description' => $desc ?: 'Perfil na Cultura da Quebrada.',
            'url' => $site."/@{$p->slug}", 'type' => 'profile', 'image' => $og->profileImage($p),
            'extra' => ['profile:username' => $p->slug],
        ]);
    }

    /** GET /cultura/og/post/{id} — prévia de uma publicação pública (mural ou grupo aberto). */
    public function ogPost(int $id, CultureOgService $og): Response
    {
        $post = $this->social->visiblePosts(null)->with(['profile.avatar', 'profile.municipality:id,name,uf', 'profile.region:id,name', 'author', 'media', 'group'])->find($id);
        if (! $post) {
            return $og->html(['title' => 'Cultura da Quebrada', 'description' => 'Publicação não encontrada ou só para membros.', 'url' => $og->site(), 'image' => $og->fallbackImage()], 404);
        }
        $who = $post->profile?->name ?? $post->author?->name ?? 'Cultura da Quebrada';
        $text = trim(($post->work_title ? "{$post->work_title}. " : '').($post->body ?? ''));
        $photo = $post->media->where('status', 'ready')->sortBy('position')->first();
        $image = $og->mediaImage($photo, $photo?->alt ?: "Publicação de {$who}") ?? ($post->profile ? $og->profileImage($post->profile) : $og->fallbackImage());

        return $og->html([
            'title' => $post->group ? "{$who} no grupo {$post->group->name}" : "{$who} na Cultura da Quebrada",
            'description' => $text ?: 'Veja a publicação na Cultura da Quebrada.', 'url' => $og->site()."/post/{$post->id}", 'type' => 'article', 'image' => $image,
            'extra' => ['article:published_time' => $post->created_at?->toIso8601String()],
        ]);
    }

    /** GET /cultura/og/grupo/{slug} — prévia de um grupo. */
    public function ogGroup(string $slug, CultureOgService $og): Response
    {
        $g = CultureGroup::with('avatar')->where('slug', $slug)->where('status', 'active')->first();
        if (! $g) {
            return $og->html(['title' => 'Cultura da Quebrada', 'description' => 'Grupo não encontrado.', 'url' => $og->site().'/grupos', 'image' => $og->fallbackImage()], 404);
        }
        $desc = trim(($g->description ? rtrim($g->description, '. ').'. ' : '').$g->members_count.' '.($g->members_count === 1 ? 'membro' : 'membros').' · grupo '.($g->visibility === 'public' ? 'aberto' : 'fechado').'.');

        return $og->html(['title' => "{$g->name} · grupo na Cultura da Quebrada", 'description' => $desc, 'url' => $og->site()."/grupos/{$g->slug}",
            'image' => $og->mediaImage($g->avatar, "Grupo {$g->name}") ?? $og->fallbackImage()]);
    }
}
