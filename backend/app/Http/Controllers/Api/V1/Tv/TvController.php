<?php

namespace App\Http\Controllers\Api\V1\Tv;

use App\Domains\Botecos\Services\BtMedia;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tv\Engine\Guide;
use App\Domains\Tv\Models\TvBanner;
use App\Domains\Tv\Models\TvBlock;
use App\Domains\Tv\Models\TvCategory;
use App\Domains\Tv\Models\TvEpisode;
use App\Domains\Tv\Models\TvProgram;
use App\Domains\Tv\Models\TvReport;
use App\Domains\Tv\Models\TvSlot;
use App\Domains\Tv\Models\TvStream;
use App\Domains\Tv\Services\AudienceService;
use App\Domains\Tv\Services\ScheduleService;
use App\Domains\Tv\Services\TvImages;
use App\Domains\Tv\Services\TvView;
use App\Domains\Tv\Services\UploadService;
use App\Domains\Tv\Support\TvApp;
use App\Domains\Tv\Support\TvCatalog;
use App\Domains\Tv\Support\TvSettings;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use App\Support\Og\OgHtml;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;

/** TV da Quebrada (ADR-103): início, canais, programas, grade, ao vivo, reprodução, denúncia, prévia de link e sitemap. */
class TvController extends Controller
{
    private const PER_PAGE = 24;

    public function __construct(private readonly ScheduleService $schedule, private readonly AudienceService $audience) {}

    /** Só arrays no cache (nada de objetos serializados). */
    private static function plain(mixed $data): array
    {
        return json_decode((string) json_encode($data), true);
    }

    private static function agent(Request $r): string
    {
        return mb_substr((string) $r->userAgent(), 0, 300);
    }

    private function channel(string $slug): TvCategory
    {
        return TvCategory::whereNull('parent_id')->where('active', true)->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Canal não encontrado.', 404);
    }

    private function program(string $slug): TvProgram
    {
        return TvView::programs()->with('people')->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Programa não encontrado.', 404);
    }

    /** GET /tv/catalogo — menu e listas fixas. */
    public function catalog(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('tv:catalog', 300, fn () => self::plain([
            'slogan' => TvSettings::get('slogan'), 'timezone' => TvSettings::tz(), 'ratings' => TvCatalog::RATINGS, 'report_reasons' => TvCatalog::REPORT_REASONS,
            'channels' => TvCategory::with(['children' => fn ($q) => $q->where('active', true)->orderBy('position')])->whereNull('parent_id')->where('active', true)->orderBy('position')->orderBy('id')->get()
                ->map(fn ($c) => $c->only('id', 'slug', 'name', 'description', 'icon', 'in_menu') + ['image' => TvImages::url($c->image_path), 'categories' => $c->children->map(fn ($x) => $x->only('id', 'slug', 'name'))]),
        ]))]);
    }

    /** GET /tv/inicio — blocos na ordem do painel; fileira sem conteúdo não é enviada. */
    public function home(): JsonResponse
    {
        return response()->json(['data' => Cache::remember(TvApp::cacheKey('home'), 60, function () {
            $cards = fn ($q, int $n) => $q->limit($n)->get()->map(fn ($p) => TvView::card($p));
            $out = [];
            foreach (TvBlock::with('category')->where('active', true)->orderBy('position')->orderBy('id')->get() as $b) {
                $row = ['type' => $b->type, 'title' => $b->title];
                if ($b->type === 'hero') {
                    $row['banners'] = TvBanner::showing()->with(['program' => fn ($q) => $q->live()->playable()->with('category:id,slug,name')])->orderBy('position')->orderBy('id')->limit(8)->get()
                        ->map(fn ($x) => ['title' => $x->title, 'subtitle' => $x->subtitle, 'image' => TvImages::url($x->image_path), 'program' => $x->program?->slug, 'category' => TvView::category($x->program?->category), 'rating' => $x->program?->rating])
                        // Na televisão, destaque que não leva a um vídeo que toca ali não aparece
                        ->filter(fn ($x) => $x['program'] || ! TvApp::active())->values();
                } elseif ($b->type !== 'live') {
                    $q = TvView::programs();
                    if ($b->type === 'popular') {
                        $rank = array_keys(AudienceService::popular());
                        $row['programs'] = $q->whereIn('id', $rank)->get()->sortBy(fn ($p) => array_search($p->id, $rank, true))->take($b->items)->map(fn ($p) => TvView::card($p))->values();
                    } elseif ($b->type === 'featured') {
                        $row['programs'] = $cards($q->where('featured', true)->orderBy('position')->orderByDesc('id'), $b->items);
                    } elseif ($b->type === 'recent') {
                        $row['programs'] = $cards(TvView::newest($q), $b->items);
                    } else {
                        $c = $b->category;
                        if (! $c?->active) {
                            continue;
                        }
                        $row['programs'] = $cards(TvView::newest($q->where($c->parent_id ? 'subcategory_id' : 'category_id', $c->id)), $b->items);
                        $parent = $c->parent_id ? TvCategory::whereKey($c->parent_id)->value('slug') : null;
                        $row['link'] = $parent ? "/{$parent}?categoria={$c->slug}" : "/{$c->slug}";
                    }
                    if ($row['programs']->isEmpty()) {
                        continue;
                    }
                }
                $out[] = $row;
            }

            return self::plain(['blocks' => $out]);
        })]);
    }

    /** GET /tv/agora — o que está ao vivo de verdade, o que a grade marca para agora e o que vem depois. */
    public function now(): JsonResponse
    {
        $data = Cache::remember(TvApp::cacheKey('now'), 15, function () {
            $slot = TvSlot::with(TvView::slotWith())->where('cancelled', false)->where('starts_at', '<=', now())->where('ends_at', '>', now())->orderBy('starts_at')->first();
            $next = TvSlot::with(TvView::slotWith())->where('cancelled', false)->where('starts_at', '>', now())->orderBy('starts_at')->limit(3)->get();
            $soon = TvStream::with('category:id,slug,name', 'program')->where('status', 'scheduled')->where('starts_at', '>', now()->subHours(6))->when(TvApp::active(), fn ($q) => $q->whereIn('provider', TvApp::PROVIDERS))->orderBy('starts_at')->limit(3)->get();

            return self::plain(['live' => TvStream::onAir()->when(TvApp::active(), fn ($q) => $q->whereIn('provider', TvApp::PROVIDERS))->with('category:id,slug,name', 'program')->orderByDesc('live_at')->get()->map(fn ($s) => TvView::stream($s)), 'on_air' => $slot ? TvView::slot($slot) : null,
                'next' => $next->map(fn ($x) => TvView::slot($x)), 'next_live' => $soon->map(fn ($s) => TvView::stream($s))]);
        });

        return response()->json(['data' => $data, 'meta' => ['now' => now()->toIso8601String()]]);
    }

    /** GET /tv/canais/{slug}?categoria=&pagina= */
    public function show(Request $r, string $slug): JsonResponse
    {
        $c = $this->channel($slug);
        $sub = $r->validate(['categoria' => ['nullable', 'string', 'max:80']])['categoria'] ?? null;
        $q = TvView::programs()->where('category_id', $c->id)->when($sub, fn ($x) => $x->whereHas('subcategory', fn ($y) => $y->where('slug', $sub)));
        $p = TvView::newest($q)->paginate(self::PER_PAGE, ['*'], 'pagina');
        $used = TvView::programs()->where('category_id', $c->id)->whereNotNull('subcategory_id')->setEagerLoads([])->distinct()->pluck('subcategory_id');

        return response()->json(['data' => ['slug' => $c->slug, 'name' => $c->name, 'description' => $c->description, 'icon' => $c->icon, 'image' => TvImages::url($c->image_path),
            'categories' => TvCategory::whereIn('id', $used)->where('active', true)->orderBy('position')->get(['slug', 'name']), 'programs' => collect($p->items())->map(fn ($x) => TvView::card($x))],
            'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** GET /tv/programas/{slug} */
    public function detail(string $slug): JsonResponse
    {
        $p = $this->program($slug);
        $people = fn (string $role) => $p->people->filter(fn ($x) => $x->pivot->role === $role)->map(fn ($x) => ['name' => $x->name, 'bio' => $x->bio, 'photo' => TvImages::url($x->photo_path)])->values();
        $like = TvView::programs()->whereKeyNot($p->id)->where('category_id', $p->category_id)->when($p->subcategory_id, fn ($q) => $q->orderByRaw('CASE WHEN subcategory_id = ? THEN 0 ELSE 1 END', [$p->subcategory_id]));

        return response()->json(['data' => TvView::card($p) + ['description' => $p->description, 'hosts' => $people('host'), 'guests' => $people('guest'), 'list' => $p->episodes->map(fn ($e) => TvView::episode($e)),
            'related' => TvView::newest($like)->limit(12)->get()->map(fn ($x) => TvView::card($x)), 'next' => $p->slots()->where('cancelled', false)->where('ends_at', '>', now())->orderBy('starts_at')->limit(3)->pluck('starts_at')->map(fn ($d) => Carbon::parse($d)->toIso8601String())]]);
    }

    /** GET /tv/programacao?de=2026-12-27&dias=1&canal=cultura&categoria=cultura-shows */
    public function guide(Request $r): JsonResponse
    {
        $f = $r->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'dias' => ['nullable', 'integer', 'between:1,7'], 'canal' => ['nullable', 'string', 'max:80'], 'categoria' => ['nullable', 'string', 'max:80']]);
        [$from, $to] = ScheduleService::between($f['de'] ?? TvSettings::today(), (int) ($f['dias'] ?? 1));
        $slots = $this->schedule->slots($from, $to);
        $streams = TvStream::with('category:id,slug,name', 'program')->where('starts_at', '>=', $from)->where('starts_at', '<', $to)->orderBy('starts_at')->get();
        if ($sub = $f['categoria'] ?? null) {
            $id = TvCategory::where('slug', $sub)->value('id') ?? 0;
            $slots = $slots->filter(fn ($x) => $x->category_id === $id || $x->program?->subcategory_id === $id);
            $streams = $streams->filter(fn ($x) => $x->category_id === $id || $x->program?->subcategory_id === $id);
        } elseif ($ch = $f['canal'] ?? null) {
            $ids = TvCategory::where('slug', $ch)->orWhereHas('parent', fn ($q) => $q->where('slug', $ch))->pluck('id')->all();
            $slots = $slots->filter(fn ($x) => in_array($x->category_id ?? $x->program?->category_id, $ids, true));
            $streams = $streams->filter(fn ($x) => in_array($x->category_id ?? $x->program?->category_id, $ids, true));
        }
        $items = $slots->map(fn ($x) => ['kind' => 'slot'] + TvView::slot($x))->concat($streams->map(fn ($s) => ['kind' => 'stream'] + TvView::stream($s)))->sortBy('starts_at')->values();

        return response()->json(['data' => $items, 'meta' => ['today' => TvSettings::today(), 'timezone' => TvSettings::tz(), 'now' => now()->toIso8601String()]]);
    }

    /** GET /tv/busca?q= */
    public function search(Request $r): JsonResponse
    {
        $t = trim((string) $r->validate(['q' => ['required', 'string', 'min:2', 'max:80']])['q']);
        $like = '%'.addcslashes($t, '%_').'%';
        $q = TvView::programs()->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('subtitle', $like)->orWhereLikeText('description', $like)
            ->orWhereHas('episodes', fn ($e) => $e->playable()->whereLikeText('title', $like))->orWhereHas('people', fn ($p) => $p->whereLikeText('name', $like))
            ->orWhereHas('category', fn ($c) => $c->whereLikeText('name', $like))->orWhereHas('subcategory', fn ($c) => $c->whereLikeText('name', $like)));

        return response()->json(['data' => TvView::newest($q)->limit(48)->get()->map(fn ($p) => TvView::card($p))]);
    }

    /** GET /tv/cartoes?episodios=1,2&programas=a,b — cartões do que está guardado no aparelho e continua no ar. */
    public function cards(Request $r): JsonResponse
    {
        $f = $r->validate(['episodios' => ['nullable', 'string', 'max:900', 'regex:/^[0-9,]+$/'], 'programas' => ['nullable', 'string', 'max:6000', 'regex:/^[a-z0-9,-]+$/']]);

        return response()->json(['data' => ['episodes' => TvAccountController::episodeCards(array_map(intval(...), array_slice(explode(',', $f['episodios'] ?? ''), 0, 50))),
            'programs' => TvView::programs()->whereIn('slug', array_slice(explode(',', $f['programas'] ?? ''), 0, 60))->get()->map(fn ($p) => TvView::card($p))]]);
    }

    /** GET /tv/ao-vivo/{id} */
    public function stream(int $id): JsonResponse
    {
        return response()->json(['data' => TvView::stream(TvStream::with('category:id,slug,name', 'program')->findOrFail($id))]);
    }

    // ------------------------------------------------------------------ reprodução e audiência

    /** POST /tv/assistir — abre a reprodução. É o único lugar que entrega o endereço do vídeo, e só do que está no ar. */
    public function play(Request $r): JsonResponse
    {
        $d = $r->validate(['episode' => ['required_without:stream', 'integer'], 'stream' => ['required_without:episode', 'integer'], 'slot' => ['nullable', 'integer']]);
        $e = $s = $offset = null;
        if (! empty($d['episode'])) {
            $e = TvEpisode::playable()->with('media')->whereHas('program', fn ($q) => $q->live()->whereHas('category', fn ($c) => $c->where('active', true)))->find($d['episode']);
            // Acompanhar a grade: o ponto é calculado aqui, pelo relógio do servidor
            if ($e && ! empty($d['slot']) && ($x = TvSlot::where('cancelled', false)->where('program_id', $e->program_id)->find($d['slot']))) {
                $offset = Guide::offset(now()->timestamp, $x->starts_at->timestamp, $x->ends_at->timestamp, $e->media->duration_seconds);
            }
        } else {
            $s = TvStream::onAir()->when(TvApp::active(), fn ($q) => $q->whereIn('provider', TvApp::PROVIDERS))->find($d['stream']);
        }
        $src = $e?->media ?? $s;
        if (! $src) {
            throw new TrackingException('unavailable', $s === null && ! empty($d['stream']) ? 'Esta transmissão não está no ar.' : 'Este vídeo não está mais no ar.', 404);
        }

        return response()->json(['data' => ['token' => $this->audience->open($e, $s, $r->ip(), self::agent($r)), 'provider' => $src->provider, 'ref' => $src->ref, 'live' => (bool) $s, 'duration' => $e?->media->duration_seconds, 'offset' => $offset]]);
    }

    /** POST /tv/assistir/{token} */
    public function beat(Request $r, string $token): Response
    {
        $d = $r->validate(['watched' => ['required', 'integer', 'between:0,3600'], 'position' => ['required', 'integer', 'between:0,864000'], 'duration' => ['nullable', 'integer', 'between:1,86400']]);
        $this->audience->beat($token, $d['watched'], $d['position'], $d['duration'] ?? null);

        return response()->noContent();
    }

    /** POST /tv/visitas {canal?} */
    public function visit(Request $r): Response
    {
        $slug = $r->validate(['canal' => ['nullable', 'string', 'max:80']])['canal'] ?? null;
        $this->audience->visit($slug ? $this->channel($slug)->id : 0, $r->ip(), self::agent($r));

        return response()->noContent();
    }

    /** POST /tv/denuncias — denúncia, ou pedido de remoção de quem tem direito sobre o conteúdo (com contato para resposta). */
    public function report(Request $r): JsonResponse
    {
        $d = $r->validate(['kind' => ['required', 'in:report,removal'], 'reason' => ['required', Rule::in(array_keys(TvCatalog::REPORT_REASONS))], 'note' => ['nullable', 'required_if:kind,removal', 'string', 'max:1500'],
            'contact' => ['nullable', 'required_if:kind,removal', 'string', 'max:190'], 'program' => ['nullable', 'required_without:stream', 'string', 'max:120'], 'episode' => ['nullable', 'integer'], 'stream' => ['nullable', 'integer']],
            ['note.required_if' => 'Conte qual é o seu direito sobre o conteúdo.', 'contact.required_if' => 'Deixe um e-mail ou telefone para a resposta.']);
        $p = ! empty($d['program']) ? $this->program($d['program']) : null;
        $e = $p && ! empty($d['episode']) ? $p->episodes->firstWhere('id', $d['episode']) : null;
        $s = ! $p ? TvStream::findOrFail($d['stream']) : null;
        TvReport::create(['kind' => $d['kind'], 'reason' => $d['reason'], 'note' => TvCatalog::clean($d['note'] ?? null, 1500), 'contact' => TvCatalog::clean($d['contact'] ?? null, 190), 'program_id' => $p?->id, 'episode_id' => $e?->id, 'stream_id' => $s?->id,
            'snapshot' => mb_substr($p ? $p->title.($e && $e->title !== $p->title ? " · {$e->title}" : '') : $s->title, 0, 400), 'status' => 'open']);

        return response()->json(['ok' => true], 201);
    }

    // ------------------------------------------------------------------ busca e prévia de link

    private function siteInfo(): array
    {
        return ['name' => 'TV da Quebrada', 'tagline' => 'TV da Quebrada: a televisão da nossa comunidade', 'url' => TvView::site(), 'desc' => 'Shows, notícias, cultura, turismo, gastronomia e moda da região, com programação própria e transmissões ao vivo.'];
    }

    private static function e(?string $v): string
    {
        return htmlspecialchars((string) $v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function image(?string $path, ?string $fallback, string $alt): array
    {
        $img = $path ? OgCoverImage::from(BtMedia::diskName(), $path, TvImages::OG_FOLDER) : null;

        return $img ? ['image' => $img['url'], 'image_type' => $img['type'], 'image_width' => $img['width'], 'image_height' => $img['height'], 'image_alt' => $alt]
            : ($fallback ? ['image' => $fallback, 'image_type' => 'image/jpeg', 'image_alt' => $alt] : []);
    }

    /** Dados estruturados: VideoObject do programa avulso; TVSeries com os episódios na série. */
    private static function schema(TvProgram $p, string $url): array
    {
        $c = TvView::card($p);
        $video = fn (TvEpisode $e) => array_filter(['@type' => 'VideoObject', 'name' => $e->title, 'description' => $e->description ?: $p->description, 'thumbnailUrl' => TvView::episodeImage($e) ?? $c['cover'], 'uploadDate' => ($e->publish_at ?? $p->publish_at)?->toIso8601String(),
            'duration' => $e->media?->duration_seconds ? 'PT'.$e->media->duration_seconds.'S' : null, 'embedUrl' => $e->media?->provider === 'youtube' ? 'https://www.youtube.com/embed/'.rawurlencode($e->media->ref) : null, 'contentUrl' => $e->media?->provider === 'mp4' ? $e->media->ref : null]);
        if ($p->kind === 'single') {
            return ['@context' => 'https://schema.org', 'url' => $url, 'contentRating' => $p->rating] + $video($p->episodes->first());
        }

        return array_filter(['@context' => 'https://schema.org', '@type' => 'TVSeries', 'name' => $p->title, 'url' => $url, 'description' => $p->description, 'image' => $c['cover'], 'contentRating' => $p->rating,
            'episode' => $p->episodes->take(50)->map(fn ($e) => array_filter(['@type' => 'TVEpisode', 'name' => $e->title, 'episodeNumber' => $e->number, 'url' => "{$url}/{$e->slug}", 'video' => $video($e)]))->values()->all()]);
    }

    /** GET /tv/og/programa/{slug}/{episode?} */
    public function ogProgram(string $slug, ?string $episode = null): Response
    {
        $p = $this->program($slug);
        $e = $episode ? ($p->episodes->firstWhere('slug', $episode) ?? throw new TrackingException('not_found', 'Episódio não encontrado.', 404)) : null;
        $url = TvView::site("/programa/{$p->slug}");
        $title = $e ? "{$e->title} · {$p->title}" : $p->title;
        $names = $p->people->pluck('name')->unique()->join(', ');
        $body = '<h1>'.self::e($title).'</h1><p>'.self::e($p->category->name).'</p><p>'.nl2br(self::e($e?->description ?: $p->description)).'</p>'.($names ? '<p>Com '.self::e($names).'</p>' : '');
        if ($p->kind === 'series') {
            $body .= '<h2>Episódios</h2><ul>'.$p->episodes->map(fn ($x) => '<li><a href="'.self::e("{$url}/{$x->slug}").'">'.self::e($x->title).'</a></li>')->implode('').'</ul>';
        }

        return OgHtml::render($this->siteInfo(), ['type' => 'video.other', 'title' => $title, 'page_title' => "{$title} | TV da Quebrada", 'description' => mb_substr((string) preg_replace('/\s+/', ' ', ($e?->description ?: $p->description) ?? ''), 0, 200),
            'url' => $e ? "{$url}/{$e->slug}" : $url, 'jsonld' => self::schema($p, $url), 'body' => $body] + $this->image($e?->cover_path ?: ($p->banner_path ?: $p->cover_path), TvView::episodeImage($e ?? $p->episodes->first()), $title));
    }

    /** GET /tv/og/canal/{slug} */
    public function ogChannel(string $slug): Response
    {
        $c = $this->channel($slug);
        $list = TvView::newest(TvView::programs()->where('category_id', $c->id))->limit(100)->get();
        $body = '<h1>'.self::e($c->name).'</h1><p>'.self::e($c->description).'</p><ul>'.$list->map(fn ($p) => '<li><a href="'.self::e(TvView::site("/programa/{$p->slug}")).'">'.self::e($p->title).'</a> '.self::e($p->subtitle).'</li>')->implode('').'</ul>';

        return OgHtml::render($this->siteInfo(), ['type' => 'website', 'title' => "{$c->name} na TV da Quebrada", 'page_title' => "{$c->name}: programas e vídeos | TV da Quebrada", 'description' => $c->description, 'url' => TvView::site("/{$c->slug}"), 'body' => $body]
            + $this->image($c->image_path ?: $list->first(fn ($p) => $p->cover_path)?->cover_path, null, $c->name));
    }

    /** GET /tv/sitemap.xml — servido em tv.daquebrada.app.br/sitemap.xml pelo Nginx. */
    public function sitemap(): Response
    {
        $xml = Cache::remember('tv:sitemap', 900, function () {
            $u = fn (string $path, ?string $mod = null) => '<url><loc>'.htmlspecialchars(TvView::site($path), ENT_XML1).'</loc>'.($mod ? "<lastmod>{$mod}</lastmod>" : '').'</url>';
            $out = $u('/').$u('/programacao').$u('/privacidade');
            foreach (TvCategory::whereNull('parent_id')->where('active', true)->orderBy('position')->pluck('slug') as $s) {
                $out .= $u("/{$s}");
            }
            foreach (TvView::programs()->orderByDesc('id')->limit(5000)->get() as $p) {
                $out .= $u("/programa/{$p->slug}", $p->updated_at?->format('Y-m-d'));
                if ($p->kind === 'series') {
                    foreach ($p->episodes->take(200) as $e) {
                        $out .= $u("/programa/{$p->slug}/{$e->slug}", $e->updated_at?->format('Y-m-d'));
                    }
                }
            }

            return '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$out.'</urlset>';
        });

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8', 'Cache-Control' => 'public, max-age=900']);
    }

    /** POST /tv/envios/aviso — aviso assinado do serviço de vídeo; a situação é sempre conferida lá. */
    public function uploadNotice(Request $r, UploadService $uploads): Response
    {
        $h = fn (string $k) => $r->header("X-BunnyStream-Signature{$k}", '');
        abort_unless($uploads->notice($r->getContent(), ['signature' => $h(''), 'version' => $h('-Version'), 'algorithm' => $h('-Algorithm')]), 401);

        return response()->noContent();
    }
}
