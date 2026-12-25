<?php

namespace App\Http\Controllers\Api\V1\Carangos;

use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Models\CarEventPhoto;
use App\Domains\Carangos\Models\CarEventReport;
use App\Domains\Carangos\Services\CarEventPhotoService;
use App\Domains\Carangos\Services\CarEventService;
use App\Domains\Carangos\Support\EventCatalog;
use App\Http\Controllers\Controller;
use App\Support\Og\OgCoverImage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Agenda dos Antigos: feed público, página do evento e área do organizador. */
class CarEventsController extends Controller
{
    public function __construct(private readonly CarEventService $events, private readonly CarEventPhotoService $photos) {}

    // Público

    /** GET /carangos/events — agenda por data */
    public function index(Request $r): JsonResponse
    {
        $f = $r->validate([
            'when' => ['nullable', Rule::in(array_keys(EventCatalog::WHEN))],
            'municipality_id' => ['nullable', 'integer'],
            'kind' => ['nullable', Rule::in(array_keys(EventCatalog::KINDS))],
            'theme' => ['nullable', Rule::in(array_keys(EventCatalog::THEMES))],
            'free' => ['nullable', 'boolean'],
        ]);
        $page = $this->events->agenda($f, (int) $r->query('per_page', 20));

        return response()->json(['data' => collect($page->items())->map->card()->values(), 'meta' => ['page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()]]);
    }

    /** GET /carangos/events/feed — novidades (eventos novos e atualizações dos organizadores) */
    public function feed(): JsonResponse
    {
        return response()->json(['data' => Cache::remember('carangos:events:feed', 60, fn () => $this->events->feed())]);
    }

    /** GET /carangos/events/{id} */
    public function show(Request $r, int $id): JsonResponse
    {
        $u = $r->user('sanctum');
        $e = CarEvent::with([...CarEventService::WITH, 'updates'])->find($id);
        $mine = $u && $e && $e->user_id === $u->id;
        abort_unless($e && ($e->status === 'published' || $e->status === 'cancelled' || $mine), 404, 'Evento não encontrado.');
        if ($e->status === 'published' && Cache::add('carangos-event-view:'.$e->id.':'.sha1($r->ip().'|'.($u?->id ?? '')), 1, 6 * 3600)) {
            CarEvent::whereKey($e->id)->increment('views');
        }
        $rsvp = $u ? DB::table('car_event_rsvps')->where('user_id', $u->id)->where('car_event_id', $e->id)->first() : null;

        return response()->json(['data' => [
            ...$e->card(),
            'body' => $e->body,
            'address' => $e->address,
            'lat' => $e->lat, 'lng' => $e->lng,
            'organizer_url' => $e->organizer_url,
            'photos' => $e->photos->where('status', 'ready')->map->toApiArray()->values(),
            'updates' => $e->updates->map->toApiArray()->values(),
            'mine' => $mine,
            'going' => (bool) $rsvp,
            'exhibiting' => (bool) ($rsvp->exhibiting ?? false),
            'more' => CarEvent::visible()->where('id', '!=', $e->id)->where('starts_at', '>=', now())->with(CarEventService::WITH)->orderBy('starts_at')->limit(4)->get()->map->card()->values(),
        ]]);
    }

    /** GET /carangos/events/{id}/ics — "Salvar na agenda" */
    public function ics(int $id): Response
    {
        $e = CarEvent::visible()->with('municipality:id,name')->findOrFail($id);

        return response($this->events->ics($e))->header('Content-Type', 'text/calendar; charset=utf-8')
            ->header('Content-Disposition', 'attachment; filename="'.$e->slug.'.ics"')->header('Cache-Control', 'public, max-age=300');
    }

    /** POST /carangos/events/{id}/report */
    public function report(Request $r, int $id): Response
    {
        $d = $r->validate(['reason' => ['required', Rule::in(array_keys(EventCatalog::REPORT_REASONS))], 'details' => ['nullable', 'string', 'max:500']]);
        CarEventReport::create(['car_event_id' => CarEvent::visible()->findOrFail($id)->id, 'user_id' => $r->user('sanctum')?->id, ...$d]);

        return response()->noContent();
    }

    /** GET /carangos/events/og/{id} — Open Graph para robôs de redes sociais */
    public function og(int $id): Response
    {
        $e = CarEvent::visible()->with(['photos', 'municipality:id,name,uf', 'region:id,name'])->find($id);
        $site = rtrim((string) config('onibus.carangos_frontend_url'), '/');
        $x = fn ($s) => htmlspecialchars((string) $s, ENT_QUOTES);
        if (! $e) {
            [$title, $desc, $img, $url] = ['Agenda dos Antigos · Carangos da Quebrada', 'Encontros, exposições e passeios de carros e motos antigos no DF e Entorno.', $site.'/og-image.png', $site.'/antigos'];
        } else {
            $when = $e->starts_at->locale('pt_BR')->translatedFormat('d \d\e F \à\s H\hi');
            $title = ($e->status === 'cancelled' ? 'CANCELADO · ' : '').$e->title;
            $desc = "{$when} · {$e->venue}, ".($e->region?->name ?? $e->municipality?->name).' · '.$e->summary;
            $cover = $e->cover();
            $jpg = $cover && $cover->widths ? OgCoverImage::from((string) config('onibus.realestate.photo_disk'), $cover->path((int) max($cover->widths)), 'og/carangos-eventos') : null;
            $img = $jpg['url'] ?? $site.'/og-image.png';
            $url = $site."/antigos/evento/{$e->slug}-{$e->id}";
        }
        $html = '<!doctype html><html lang="pt-BR"><head><meta charset="utf-8"><title>'.$x($title).'</title>'
            .'<meta name="description" content="'.$x($desc).'"><link rel="canonical" href="'.$x($url).'">'
            .'<meta property="og:type" content="website"><meta property="og:site_name" content="Carangos da Quebrada"><meta property="og:locale" content="pt_BR">'
            .'<meta property="og:title" content="'.$x($title).'"><meta property="og:description" content="'.$x($desc).'"><meta property="og:url" content="'.$x($url).'">'
            .'<meta property="og:image" content="'.$x($img).'"><meta property="og:image:alt" content="'.$x($title).'">'
            .(! empty($jpg) ? '<meta property="og:image:type" content="image/jpeg"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630">' : '')
            .'<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="'.$x($title).'"><meta name="twitter:description" content="'.$x($desc).'"><meta name="twitter:image" content="'.$x($img).'">'
            .'</head><body><a href="'.$x($url).'">'.$x($title).'</a></body></html>';

        return response($html, $e ? 200 : 404)->header('Content-Type', 'text/html; charset=utf-8')->header('Cache-Control', 'public, max-age=600');
    }

    // Organizador (login)

    private function rules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'kind' => [$req, Rule::in(array_keys(EventCatalog::KINDS))],
            'title' => [$req, 'string', 'min:8', 'max:120'],
            'summary' => [$req, 'string', 'min:20', 'max:280'],
            'body' => [$req, 'string', 'min:20', 'max:5000'],
            'themes' => ['nullable', 'array'], 'themes.*' => ['string'],
            'starts_at' => [$req, 'date'],
            'ends_at' => ['nullable', 'date'],
            'venue' => [$req, 'string', 'min:3', 'max:120'],
            'address' => ['nullable', 'string', 'max:160'],
            'municipality_id' => [$req, 'integer', 'exists:municipalities,id'],
            'administrative_region_id' => ['nullable', 'integer', 'exists:administrative_regions,id'],
            'lat' => ['nullable', 'numeric', 'between:-90,90', 'required_with:lng'],
            'lng' => ['nullable', 'numeric', 'between:-180,180', 'required_with:lat'],
            'free' => ['nullable', 'boolean'],
            'entry_info' => ['nullable', 'string', 'max:120'],
            'exhibitors_welcome' => ['nullable', 'boolean'],
            'organizer' => [$req, 'string', 'min:2', 'max:80'],
            'organizer_url' => ['nullable', 'string', 'max:255'],
            'accept_terms' => [$create ? 'accepted' : 'nullable'],
        ];
    }

    private function mine(Request $r, int $id): CarEvent
    {
        $e = CarEvent::with([...CarEventService::WITH, 'updates'])->find($id);
        abort_unless($e && $e->user_id === $r->user()->id, 404, 'Evento não encontrado.');

        return $e;
    }

    private function full(CarEvent $e): array
    {
        return [
            ...$e->card(),
            ...$e->only(['body', 'address', 'municipality_id', 'administrative_region_id', 'lat', 'lng', 'organizer_url', 'rejection_reason', 'views']),
            'themes' => $e->themes ?? [],
            'photos' => $e->photos->map->toApiArray()->values(),
            'updates' => $e->updates->map->toApiArray()->values(),
            'exhibitors_count' => DB::table('car_event_rsvps')->where('car_event_id', $e->id)->where('exhibiting', true)->count(),
        ];
    }

    public function mineIndex(Request $r): JsonResponse
    {
        return response()->json(['data' => CarEvent::where('user_id', $r->user()->id)->with([...CarEventService::WITH, 'updates'])->orderByDesc('starts_at')->get()->map(fn ($e) => $this->full($e))->values()]);
    }

    public function mineShow(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->full($this->mine($r, $id))]);
    }

    public function store(Request $r): JsonResponse
    {
        $e = $this->events->create($r->user(), $r->validate($this->rules(true)));

        return response()->json(['data' => $this->full($e->load([...CarEventService::WITH, 'updates']))], 201);
    }

    public function update(Request $r, int $id): JsonResponse
    {
        $e = $this->events->update($r->user(), $this->mine($r, $id), $r->validate($this->rules(false)));

        return response()->json(['data' => $this->full($e->load([...CarEventService::WITH, 'updates']))]);
    }

    public function destroy(Request $r, int $id): Response
    {
        $e = $this->mine($r, $id);
        abort_unless(in_array($e->status, ['pending', 'rejected'], true), 422, 'Evento publicado não se apaga: cancele, assim quem marcou "Vou" fica sabendo.');
        foreach ($e->photos as $p) {
            $this->photos->delete($p);
        }
        $e->delete();

        return response()->noContent();
    }

    public function postUpdate(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['body' => ['required', 'string', 'min:5', 'max:1000']]);
        $up = $this->events->postUpdate($r->user(), $this->mine($r, $id), 'info', $d['body']);
        Cache::forget('carangos:events:feed');

        return response()->json(['data' => $up->toApiArray()], 201);
    }

    public function cancel(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        $e = $this->events->cancel($r->user(), $this->mine($r, $id), $d['reason']);
        Cache::forget('carangos:events:feed');

        return response()->json(['data' => $this->full($e->load([...CarEventService::WITH, 'updates']))]);
    }

    public function rsvp(Request $r, int $id): JsonResponse
    {
        $d = $r->validate(['going' => ['required', 'boolean'], 'exhibiting' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->events->rsvp($r->user(), CarEvent::findOrFail($id), (bool) $d['going'], (bool) ($d['exhibiting'] ?? false))]);
    }

    /** Eventos em que marquei "Vou" (próximos primeiro). */
    public function going(Request $r): JsonResponse
    {
        $ids = DB::table('car_event_rsvps')->where('user_id', $r->user()->id)->pluck('car_event_id');

        return response()->json(['data' => CarEvent::visible()->whereIn('id', $ids)->with(CarEventService::WITH)->orderByRaw('starts_at < ?', [now()->subHours(6)])->orderBy('starts_at')->get()->map->card()->values()]);
    }

    public function uploadPhoto(Request $r, int $id): JsonResponse
    {
        $e = $this->mine($r, $id);
        abort_if($e->status === 'cancelled', 422, 'Evento cancelado.');
        $r->validate(['photo' => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.realestate.max_upload_mb'))]]);

        return response()->json(['data' => $this->photos->upload($e, $r->file('photo'))->toApiArray()], 201);
    }

    public function reorderPhotos(Request $r, int $id): Response
    {
        $d = $r->validate(['ids' => ['required', 'array'], 'ids.*' => ['integer']]);
        $this->photos->reorder($this->mine($r, $id), $d['ids']);

        return response()->noContent();
    }

    public function deletePhoto(Request $r, int $id, int $photoId): Response
    {
        $e = $this->mine($r, $id);
        $this->photos->delete(CarEventPhoto::where('car_event_id', $e->id)->findOrFail($photoId));

        return response()->noContent();
    }
}
