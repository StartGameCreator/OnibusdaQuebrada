<?php

namespace App\Http\Controllers\Api\V1\Eventos;

use App\Domains\Events\Models\EvComment;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Events\Services\EngagementService;
use App\Domains\Events\Services\EventImageService;
use App\Domains\Events\Support\EventCatalog;
use App\Domains\Learning\Services\CourseVideo;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Eventos da Quebrada — público (ADR-056). */
class EventosPublicController extends Controller
{
    private const WITH_COVERAGE = ['cover', 'municipality', 'partner'];

    private const WITH_EVENT = ['flyer', 'municipality', 'partner'];

    public function __construct(private readonly EngagementService $engage) {}

    public function catalog(): JsonResponse
    {
        return response()->json(['data' => [
            'genres' => EventCatalog::GENRES, 'ages' => EventCatalog::AGE, 'removal_reasons' => EventCatalog::REMOVAL_REASONS,
            'partner_kinds' => EvPartner::KINDS, 'ticket_hosts' => EventCatalog::TICKET_HOSTS,
            'cities' => Cache::remember('ev:cities', 600, fn () => DB::table('municipalities')->whereIn('id', EvCoverage::published()->whereNotNull('municipality_id')->select('municipality_id')->toBase()
                ->union(EvEvent::published()->select('municipality_id')->toBase()))->orderBy('name')->get(['id', 'name', 'uf'])),
        ]]);
    }

    /** GET /eventos/home */
    public function home(): JsonResponse
    {
        $tz = config('onibus.pros.timezone', 'America/Sao_Paulo');
        $featured = EvCoverage::published()->with(self::WITH_COVERAGE)->where('featured', true)->latest('published_at')->limit(5)->get();
        $latest = EvCoverage::published()->with(self::WITH_COVERAGE)->whereNotIn('id', $featured->pluck('id'))->latest('published_at')->limit(12)->get();
        $week = EvEvent::published()->with(self::WITH_EVENT)->where('starts_at', '>=', now()->subHours(6))->where('starts_at', '<=', now()->addDays(10))
            ->orderByDesc('featured')->orderBy('starts_at')->limit(12)->get();
        $videos = EvCoverage::published()->with(self::WITH_COVERAGE)->whereNotNull('video_provider')->latest('published_at')->limit(6)->get();

        return response()->json(['data' => [
            'featured' => $featured->map->card(), 'latest' => $latest->map->card(), 'week' => $week->map->card(), 'videos' => $videos->map->card(),
            'now' => now()->setTimezone($tz)->toIso8601String(),
        ]]);
    }

    /** GET /eventos/coberturas?q=&municipality_id=&uf=&mes=YYYY-MM&page= */
    public function coverages(Request $r): JsonResponse
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'municipality_id' => ['nullable', 'integer'], 'uf' => ['nullable', 'string', 'size:2'],
            'mes' => ['nullable', 'regex:/^\d{4}-\d{2}$/'], 'video' => ['nullable', 'boolean'], 'page' => ['nullable', 'integer', 'min:1', 'max:500']]);
        $q = EvCoverage::published()->with(self::WITH_COVERAGE)
            ->when($f['municipality_id'] ?? null, fn ($q, $m) => $q->where('municipality_id', $m))
            ->when(($f['uf'] ?? null) && empty($f['municipality_id']), fn ($q) => $q->whereHas('municipality', fn ($m) => $m->where('uf', strtoupper($f['uf']))))
            ->when($f['mes'] ?? null, fn ($q, $m) => $q->whereBetween('happened_on', [$m.'-01', date('Y-m-t', strtotime($m.'-01'))]))
            ->when(! empty($f['video']), fn ($q) => $q->whereNotNull('video_provider'))
            ->when($f['q'] ?? null, function ($q, $t) {
                $like = '%'.addcslashes($t, '%_\\').'%';
                $q->where(fn ($w) => $w->whereLikeText('title', $like)->orWhereLikeText('venue', $like)->orWhereLikeText('subtitle', $like)->orWhereLikeText('photographer_credit', $like));
            })
            ->latest('happened_on')->latest('published_at');
        $p = $q->paginate(18, ['*'], 'page', (int) ($f['page'] ?? 1));

        return response()->json(['data' => collect($p->items())->map->card(), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    private function photosPage(EvCoverage $c, int $page, ?int $uid): array
    {
        $p = EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->where('role', 'photo')->visible()
            ->orderBy('position')->orderBy('id')->paginate(60, ['*'], 'page', $page);
        $ids = collect($p->items())->pluck('id');
        $liked = $uid ? DB::table('ev_likes')->where('user_id', $uid)->where('target_type', 'photo')->whereIn('target_id', $ids)->pluck('target_id')->all() : [];
        $tagged = $uid ? DB::table('ev_photo_tags')->where('user_id', $uid)->whereIn('ev_media_id', $ids)->pluck('ev_media_id')->all() : [];

        return [
            'data' => collect($p->items())->map(fn ($m) => $m->toApiArray() + ['liked' => in_array($m->id, $liked), 'me' => in_array($m->id, $tagged)])->values(),
            'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()],
        ];
    }

    /** GET /eventos/coberturas/{slug} */
    public function coverage(Request $r, string $slug): JsonResponse
    {
        $c = EvCoverage::published()->with([...self::WITH_COVERAGE, 'event.flyer', 'event.municipality', 'partner.avatar', 'partner.municipality'])->where('slug', $slug)->firstOrFail();
        if (Cache::add("ev:view:c:{$c->id}:".sha1((string) $r->ip()), 1, 86400)) {
            $c->increment('views');
        }
        $uid = $r->user('sanctum')?->id;
        $related = EvCoverage::published()->with(self::WITH_COVERAGE)->whereKeyNot($c->id)
            ->where(fn ($q) => $q->where('municipality_id', $c->municipality_id)->orWhere('partner_id', $c->partner_id))->latest('published_at')->limit(6)->get();

        return response()->json(['data' => $c->card() + [
            'body' => $c->body, 'embeds' => (object) CourseVideo::embedsIn($c->body), 'video' => $c->video(), 'comments_enabled' => $c->comments_enabled,
            'event' => $c->event && in_array($c->event->status, ['published', 'cancelled'], true) ? $c->event->card() : null,
            'partner_full' => $c->partner?->approved() ? $c->partner->card() : null,
            'liked' => $uid ? DB::table('ev_likes')->where(['user_id' => $uid, 'target_type' => 'coverage', 'target_id' => $c->id])->exists() : false,
            'photos' => $this->photosPage($c, 1, $uid),
            'related' => $related->map->card(),
        ]]);
    }

    public function photos(Request $r, string $slug): JsonResponse
    {
        $c = EvCoverage::published()->where('slug', $slug)->firstOrFail();

        return response()->json($this->photosPage($c, max(1, (int) $r->query('page', 1)), $r->user('sanctum')?->id));
    }

    public function comments(Request $r, string $slug): JsonResponse
    {
        $c = EvCoverage::published()->where('slug', $slug)->firstOrFail();
        $uid = $r->user('sanctum')?->id;
        $p = EvComment::with('user:id,name,avatar_url')->where('ev_coverage_id', $c->id)->where('status', 'visible')->latest('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($cm) => [
            'id' => $cm->id, 'body' => $cm->body, 'at' => $cm->created_at?->toIso8601String(), 'mine' => $uid === $cm->user_id,
            'user' => ['name' => Str::of((string) $cm->user?->name)->explode(' ')->filter()->take(2)->implode(' ') ?: 'Alguém', 'avatar' => $cm->user?->avatar_url],
        ]), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** GET /eventos/agenda?municipality_id=&uf=&genero=&de=YYYY-MM-DD&page= */
    public function agenda(Request $r): JsonResponse
    {
        $f = $r->validate(['municipality_id' => ['nullable', 'integer'], 'uf' => ['nullable', 'string', 'size:2'], 'genero' => ['nullable', Rule::in(array_keys(EventCatalog::GENRES))],
            'de' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:80'], 'page' => ['nullable', 'integer', 'min:1', 'max:200']]);
        $from = isset($f['de']) ? Carbon::parse($f['de'], config('onibus.pros.timezone'))->startOfDay() : now()->subHours(6);
        $q = EvEvent::published()->with(self::WITH_EVENT)->where('starts_at', '>=', $from)
            ->when($f['municipality_id'] ?? null, fn ($q, $m) => $q->where('municipality_id', $m))
            ->when(($f['uf'] ?? null) && empty($f['municipality_id']), fn ($q) => $q->whereHas('municipality', fn ($m) => $m->where('uf', strtoupper($f['uf']))))
            ->when($f['genero'] ?? null, fn ($q, $g) => $q->whereJsonContains('genres', $g))
            ->when($f['q'] ?? null, fn ($q, $t) => $q->where(fn ($w) => $w->whereLikeText('title', '%'.addcslashes($t, '%_\\').'%')->orWhereLikeText('venue', '%'.addcslashes($t, '%_\\').'%')))
            ->orderBy('starts_at');
        $p = $q->paginate(24, ['*'], 'page', (int) ($f['page'] ?? 1));

        return response()->json(['data' => collect($p->items())->map->card(), 'meta' => ['page' => $p->currentPage(), 'last_page' => $p->lastPage(), 'total' => $p->total()]]);
    }

    /** GET /eventos/agenda/{slug} */
    public function event(Request $r, string $slug): JsonResponse
    {
        $e = EvEvent::published()->with([...self::WITH_EVENT, 'partner.avatar'])->where('slug', $slug)->firstOrFail();
        if (Cache::add("ev:view:e:{$e->id}:".sha1((string) $r->ip()), 1, 86400)) {
            $e->increment('views');
        }
        $tz = config('onibus.pros.timezone', 'America/Sao_Paulo');
        $coverages = $e->coverages()->published()->with(self::WITH_COVERAGE)->latest('published_at')->get();

        return response()->json(['data' => $e->card() + [
            'description' => $e->description, 'address' => $e->address, 'lat' => $e->lat, 'lng' => $e->lng, 'ticket_url' => $e->ticket_url,
            'past' => ($e->ends_at ?? $e->starts_at->copy()->addHours(8))->isPast(),
            'maps_url' => 'https://www.google.com/maps/search/?api=1&query='.rawurlencode($e->lat && $e->lng ? "{$e->lat},{$e->lng}" : trim("{$e->venue}, {$e->address}, ".($e->municipality?->name ?? '').' - '.($e->municipality?->uf ?? ''))),
            'partner_full' => $e->partner?->approved() ? $e->partner->card() : null,
            'coverages' => $coverages->map->card(),
            'calendar' => ['start' => $e->starts_at->setTimezone($tz)->format('Ymd\THis'), 'end' => ($e->ends_at ?? $e->starts_at->copy()->addHours(5))->setTimezone($tz)->format('Ymd\THis'), 'tz' => $tz],
        ]]);
    }

    /** GET /eventos/parceiros/{slug} */
    public function partner(string $slug): JsonResponse
    {
        $p = EvPartner::with(['avatar', 'municipality'])->where('slug', $slug)->where('status', 'approved')->firstOrFail();

        return response()->json(['data' => $p->card() + [
            'coverages' => EvCoverage::published()->with(self::WITH_COVERAGE)->where('partner_id', $p->id)->latest('published_at')->limit(60)->get()->map->card(),
            'events' => EvEvent::published()->with(self::WITH_EVENT)->where('partner_id', $p->id)->where('starts_at', '>=', now()->subHours(6))->orderBy('starts_at')->limit(30)->get()->map->card(),
        ]]);
    }

    /** GET /eventos/fotos/{id}/baixar — JPEG em alta com marca d'água. */
    public function download(Request $r, int $id, EventImageService $img): StreamedResponse
    {
        $m = $this->engage->publicPhoto($id);
        $key = 'ev-dl:'.sha1((string) $r->ip());
        abort_unless(RateLimiter::attempt($key, (int) config('onibus.events.downloads_per_hour'), fn () => true, 3600), 429, 'Muitos downloads seguidos. Tente daqui a pouco.');
        $path = $img->download($m);
        $m->increment('downloads');
        $c = EvCoverage::find($m->owner_id);
        $name = Str::slug(Str::limit((string) $c?->title, 60, '')).'-'.$m->id.'-daquebrada.jpg';

        return Storage::disk(config('onibus.events.download_disk'))->download($path, $name, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=3600']);
    }

    /** POST /eventos/remocao — pedido de remoção (público; a foto sai do ar na hora). */
    public function removal(Request $r): JsonResponse
    {
        $d = $r->validate([
            'photo_id' => ['required', 'integer'], 'name' => ['required', 'string', 'min:2', 'max:120'], 'contact' => ['required', 'string', 'min:6', 'max:160'],
            'reason' => ['required', Rule::in(array_keys(EventCatalog::REMOVAL_REASONS))], 'message' => ['nullable', 'string', 'max:600'], 'consent' => ['accepted'],
        ]);
        $this->engage->requestRemoval($d, $r->user('sanctum'), (string) $r->ip());

        return response()->json(['data' => ['ok' => true, 'message' => 'Pronto: a foto saiu do ar agora. A equipe vai analisar o pedido e pode falar com você pelo contato informado.']], 201);
    }

    /** GET /eventos/og/{tipo}/{slug} — Open Graph para robôs de prévia de link. */
    public function og(string $type, string $slug): Response
    {
        $site = rtrim((string) config('onibus.eventos_frontend_url'), '/');
        $api = rtrim((string) config('app.url'), '/').'/api/v1';
        $e = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        [$title, $desc, $url, $img] = ['Eventos da Quebrada', 'Coberturas de festas com fotos e vídeos, e a agenda dos próximos eventos.', $site, $site.'/og-image.png'];
        if ($type === 'cobertura' && ($c = EvCoverage::published()->with(['cover', 'municipality'])->where('slug', $slug)->first())) {
            $title = Str::limit($c->title, 80);
            $desc = Str::limit(trim(($c->subtitle ? rtrim($c->subtitle, '.').'. ' : '').($c->photos_count ? "{$c->photos_count} fotos" : 'Cobertura').($c->venue ? " · {$c->venue}" : '').($c->municipality ? " · {$c->municipality->name}" : '').' · '.$c->happened_on->format('d/m/Y')), 155);
            $url = "{$site}/cobertura/{$c->slug}";
            $img = $c->cover?->visible() ? "{$api}/eventos/og-img/{$c->cover->id}.jpg" : (($c->video()['thumbnail_url'] ?? null) ?: $img);
        } elseif ($type === 'evento' && ($ev = EvEvent::published()->with(['flyer', 'municipality'])->where('slug', $slug)->first())) {
            $tz = config('onibus.pros.timezone', 'America/Sao_Paulo');
            $title = Str::limit(($ev->status === 'cancelled' ? 'CANCELADO · ' : '').$ev->title, 80);
            $desc = Str::limit($ev->starts_at->setTimezone($tz)->translatedFormat('D, d/m \à\s H\hi')." · {$ev->venue}".($ev->municipality ? " · {$ev->municipality->name}" : '').($ev->price_text ? " · {$ev->price_text}" : ''), 155);
            $url = "{$site}/evento/{$ev->slug}";
            $img = $ev->flyer?->visible() ? "{$api}/eventos/og-img/{$ev->flyer->id}.jpg" : $img;
        }
        $tags = ['og:locale' => 'pt_BR', 'og:site_name' => 'Eventos da Quebrada', 'og:type' => 'article', 'og:title' => $title, 'og:description' => $desc, 'og:url' => $url,
            'og:image' => $img, 'og:image:secure_url' => $img, 'og:image:alt' => $title];
        $meta = collect($tags)->map(fn ($v, $k) => "<meta property=\"{$e($k)}\" content=\"{$e($v)}\">")->implode("\n")
            ."\n<meta name=\"twitter:card\" content=\"summary_large_image\">\n<meta name=\"twitter:image\" content=\"{$e($img)}\">";

        return response("<!doctype html><html lang=\"pt-BR\"><head><meta charset=\"utf-8\"><title>{$e($title)}</title><meta name=\"description\" content=\"{$e($desc)}\"><link rel=\"canonical\" href=\"{$e($url)}\">\n{$meta}\n</head><body><h1>{$e($title)}</h1><p>{$e($desc)}</p><a href=\"{$e($url)}\">Abrir</a></body></html>")
            ->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }

    /** GET /eventos/og-img/{id}.jpg — capa/flyer em JPEG 1200×630 (só de conteúdo publicado). */
    public function ogImage(int $id, EventImageService $img): StreamedResponse
    {
        $m = EvMedia::query()->visible()->findOrFail($id);
        $ok = match ($m->owner_type) {
            'coverage' => EvCoverage::published()->whereKey($m->owner_id)->exists(),
            'event' => EvEvent::published()->whereKey($m->owner_id)->exists(),
            default => false,
        };
        abort_unless($ok, 404);

        return Storage::disk(config('onibus.events.download_disk'))->response($img->og($m), null, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=86400']);
    }
}
