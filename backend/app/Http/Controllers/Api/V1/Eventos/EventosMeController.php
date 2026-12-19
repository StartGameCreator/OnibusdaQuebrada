<?php

namespace App\Http\Controllers\Api\V1\Eventos;

use App\Domains\Events\Models\EvComment;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Events\Services\EngagementService;
use App\Domains\Events\Services\EventsService;
use App\Domains\Events\Services\EvMediaService;
use App\Domains\Events\Support\EventCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Eventos da Quebrada — área logada: parceiro, coberturas, agenda, curtir, comentar, "Me achei!". */
class EventosMeController extends Controller
{
    public function __construct(private readonly EventsService $events, private readonly EvMediaService $media, private readonly EngagementService $engage) {}

    private function photoRule(): array
    {
        return ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:'.(1024 * (int) config('onibus.events.max_upload_mb'))];
    }

    /** GET /eventos/me */
    public function me(Request $r): JsonResponse
    {
        $u = $r->user();
        $p = $this->events->partnerOf($u)?->load(['avatar', 'municipality']);

        return response()->json(['data' => [
            'is_team' => $this->events->isTeam($u), 'is_editor' => $this->events->isEditor($u), 'can_create' => $this->events->canCreate($u),
            'partner' => $p ? $p->card() + ['status' => $p->status, 'review_note' => $p->review_note, 'municipality_id' => $p->municipality_id] : null,
            'my_photos' => DB::table('ev_photo_tags')->where('user_id', $u->id)->count(),
        ]]);
    }

    /** POST /eventos/me/parceiro — pedir (ou atualizar) cadastro de fotógrafo/produtor. */
    public function apply(Request $r): JsonResponse
    {
        $d = $r->validate([
            'kind' => ['required', Rule::in(array_keys(EvPartner::KINDS))], 'name' => ['required', 'string', 'min:2', 'max:120'], 'bio' => ['nullable', 'string', 'max:600'],
            'instagram' => ['nullable', 'string', 'max:80'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'], 'accept_rules' => ['accepted'],
        ]);
        $p = $this->events->apply($r->user(), $d);

        return response()->json(['data' => $p->load(['avatar', 'municipality'])->card() + ['status' => $p->status]]);
    }

    public function avatar(Request $r): JsonResponse
    {
        $p = $this->events->partnerOf($r->user());
        abort_unless($p, 404, 'Peça o cadastro de parceiro primeiro.');
        $r->validate(['photo' => $this->photoRule()]);

        return response()->json(['data' => $this->media->upload('partner', $p->id, 'avatar', $r->file('photo'))->toApiArray(true)], 201);
    }

    // ── Coberturas ────────────────────────────────────────────────────────

    private function coverageRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:4', 'max:160'], 'subtitle' => ['nullable', 'string', 'max:240'], 'body' => ['nullable', 'string', 'max:60000'],
            'event_id' => ['nullable', 'integer', 'exists:ev_events,id'], 'venue' => ['nullable', 'string', 'max:140'], 'municipality_id' => ['required', 'integer', 'exists:municipalities,id'],
            'happened_on' => ['required', 'date', 'before_or_equal:today'], 'video' => ['nullable', 'string', 'max:3000'], 'photographer_credit' => ['nullable', 'string', 'max:160'],
            'comments_enabled' => ['nullable', 'boolean'], 'featured' => ['nullable', 'boolean'],
        ];
    }

    private function myCoverage(Request $r, int $id): EvCoverage
    {
        $c = EvCoverage::findOrFail($id);
        abort_unless($this->events->owns($r->user(), $c), 403);

        return $c;
    }

    private function coverageFull(EvCoverage $c): array
    {
        $c->loadMissing(['cover', 'municipality', 'partner']);

        return $c->card() + ['status' => $c->status, 'review_note' => $c->review_note, 'body' => $c->body, 'video' => $c->video(), 'event_id' => $c->event_id,
            'comments_enabled' => $c->comments_enabled, 'photographer_credit' => $c->photographer_credit, 'cover_media_id' => $c->cover_media_id];
    }

    public function coverages(Request $r): JsonResponse
    {
        $u = $r->user();
        $q = EvCoverage::with(['cover', 'municipality', 'partner'])->when(! $this->events->isEditor($u) || ! $r->boolean('todas'), fn ($q) => $q->where('created_by', $u->id))->latest('updated_at');

        return response()->json(['data' => $q->limit(200)->get()->map(fn ($c) => $c->card() + ['status' => $c->status, 'review_note' => $c->review_note])]);
    }

    public function coverageShow(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->coverageFull($this->myCoverage($r, $id))]);
    }

    public function coverageStore(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->coverageFull($this->events->saveCoverage($r->user(), $r->validate($this->coverageRules())))], 201);
    }

    public function coverageUpdate(Request $r, int $id): JsonResponse
    {
        $c = $this->myCoverage($r, $id);

        return response()->json(['data' => $this->coverageFull($this->events->saveCoverage($r->user(), $r->validate($this->coverageRules()), $c))]);
    }

    public function coverageSubmit(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->coverageFull($this->events->submitCoverage($r->user(), $this->myCoverage($r, $id)))]);
    }

    public function coverageDelete(Request $r, int $id): Response
    {
        $this->events->deleteCoverage($this->myCoverage($r, $id));

        return response()->noContent();
    }

    /** GET /eventos/me/coberturas/{id}/fotos — todas (inclusive processando e fora do ar). */
    public function photos(Request $r, int $id): JsonResponse
    {
        $c = $this->myCoverage($r, $id);
        $list = EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->where('role', 'photo')->orderBy('position')->orderBy('id')->get();
        $bytes = [(int) $list->sum('original_bytes'), (int) $list->sum('webp_bytes')];

        return response()->json(['data' => $list->map(fn ($m) => $m->toApiArray(true))->values(), 'meta' => [
            'processing' => $list->where('status', 'processing')->count(), 'failed' => $list->where('status', 'failed')->count(),
            'original_bytes' => $bytes[0], 'webp_bytes' => $bytes[1], 'max' => (int) config('onibus.events.max_photos_per_coverage'), 'cover_media_id' => $c->cover_media_id,
        ]]);
    }

    /** POST /eventos/me/coberturas/{id}/fotos — uma foto por envio (o site manda várias em paralelo). */
    public function photoUpload(Request $r, int $id): JsonResponse
    {
        $c = $this->myCoverage($r, $id);
        $r->validate(['photo' => $this->photoRule(), 'caption' => ['nullable', 'string', 'max:200']]);

        return response()->json(['data' => $this->media->upload('coverage', $c->id, 'photo', $r->file('photo'), $r->input('caption'))->toApiArray(true)], 201);
    }

    private function myPhoto(Request $r, int $id): EvMedia
    {
        $m = EvMedia::where('owner_type', 'coverage')->findOrFail($id);
        $this->myCoverage($r, $m->owner_id);

        return $m;
    }

    public function photoUpdate(Request $r, int $id): JsonResponse
    {
        $m = $this->myPhoto($r, $id);
        $m->update(['caption' => $r->validate(['caption' => ['nullable', 'string', 'max:200']])['caption'] ?? null]);

        return response()->json(['data' => $m->toApiArray(true)]);
    }

    public function photoDelete(Request $r, int $id): Response
    {
        $this->media->delete($this->myPhoto($r, $id));

        return response()->noContent();
    }

    public function cover(Request $r, int $id): JsonResponse
    {
        $c = $this->myCoverage($r, $id);
        $mid = (int) $r->validate(['media_id' => ['required', 'integer']])['media_id'];
        abort_unless(EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->visible()->whereKey($mid)->exists(), 422, 'Escolha uma foto pronta desta cobertura.');
        $c->update(['cover_media_id' => $mid]);

        return response()->json(['data' => $this->coverageFull($c)]);
    }

    public function order(Request $r, int $id): JsonResponse
    {
        $c = $this->myCoverage($r, $id);
        $ids = $r->validate(['ids' => ['required', 'array', 'max:1000'], 'ids.*' => ['integer']])['ids'];
        DB::transaction(function () use ($c, $ids) {
            foreach (array_values($ids) as $i => $mid) {
                EvMedia::where('owner_type', 'coverage')->where('owner_id', $c->id)->whereKey((int) $mid)->update(['position' => $i + 1]);
            }
        });

        return response()->json(['data' => ['ok' => true]]);
    }

    // ── Agenda ────────────────────────────────────────────────────────────

    private function eventRules(): array
    {
        return [
            'title' => ['required', 'string', 'min:3', 'max:160'], 'description' => ['nullable', 'string', 'max:8000'], 'starts_at' => ['required', 'date'],
            'ends_at' => ['nullable', 'date', 'after:starts_at'], 'venue' => ['required', 'string', 'min:2', 'max:140'], 'address' => ['nullable', 'string', 'max:200'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'lat' => ['nullable', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'numeric', 'between:-74,-28'],
            'price_text' => ['nullable', 'string', 'max:80'], 'ticket_url' => ['nullable', 'string', 'max:300'], 'genres' => ['nullable', 'array', 'max:5'],
            'genres.*' => [Rule::in(array_keys(EventCatalog::GENRES))], 'age_rating' => ['nullable', Rule::in(array_keys(EventCatalog::AGE))],
        ];
    }

    private function myEvent(Request $r, int $id): EvEvent
    {
        $e = EvEvent::findOrFail($id);
        abort_unless($this->events->owns($r->user(), $e), 403);

        return $e;
    }

    private function eventFull(EvEvent $e): array
    {
        $e->loadMissing(['flyer', 'municipality', 'partner']);

        return $e->card() + ['description' => $e->description, 'address' => $e->address, 'lat' => $e->lat, 'lng' => $e->lng, 'ticket_url' => $e->ticket_url,
            'genres_raw' => $e->genres ?? [], 'review_note' => $e->review_note];
    }

    public function events(Request $r): JsonResponse
    {
        $u = $r->user();
        $q = EvEvent::with(['flyer', 'municipality', 'partner'])->when(! $this->events->isEditor($u) || ! $r->boolean('todas'), fn ($q) => $q->where('created_by', $u->id))->latest('starts_at');

        return response()->json(['data' => $q->limit(200)->get()->map(fn ($e) => $e->card() + ['review_note' => $e->review_note])]);
    }

    public function eventShow(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->eventFull($this->myEvent($r, $id))]);
    }

    public function eventStore(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->eventFull($this->events->saveEvent($r->user(), $r->validate($this->eventRules())))], 201);
    }

    public function eventUpdate(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->eventFull($this->events->saveEvent($r->user(), $r->validate($this->eventRules()), $this->myEvent($r, $id)))]);
    }

    public function eventDelete(Request $r, int $id): Response
    {
        $this->events->deleteEvent($this->myEvent($r, $id));

        return response()->noContent();
    }

    public function eventCancel(Request $r, int $id): JsonResponse
    {
        $e = $this->myEvent($r, $id);
        $e->update(['status' => 'cancelled']);

        return response()->json(['data' => $this->eventFull($e)]);
    }

    public function flyer(Request $r, int $id): JsonResponse
    {
        $e = $this->myEvent($r, $id);
        $r->validate(['photo' => $this->photoRule()]);

        return response()->json(['data' => $this->media->upload('event', $e->id, 'flyer', $r->file('photo'))->toApiArray(true)], 201);
    }

    // ── Público logado ────────────────────────────────────────────────────

    /** POST /eventos/curtir {type: coverage|photo, id, on} */
    public function like(Request $r): JsonResponse
    {
        $d = $r->validate(['type' => ['required', Rule::in(['coverage', 'photo'])], 'id' => ['required', 'integer'], 'on' => ['required', 'boolean']]);

        return response()->json(['data' => $this->engage->toggleLike($r->user(), $d['type'], (int) $d['id'], (bool) $d['on'])]);
    }

    public function comment(Request $r, int $id): JsonResponse
    {
        $cm = $this->engage->comment($r->user(), EvCoverage::findOrFail($id), (string) $r->validate(['body' => ['required', 'string', 'max:600']])['body']);

        return response()->json(['data' => ['id' => $cm->id, 'body' => $cm->body, 'at' => $cm->created_at?->toIso8601String(), 'mine' => true]], 201);
    }

    public function commentDelete(Request $r, int $id): Response
    {
        $cm = EvComment::findOrFail($id);
        abort_unless($cm->user_id === $r->user()->id || $this->events->isEditor($r->user()), 403);
        if ($cm->status === 'visible') {
            $cm->coverage?->decrement('comments_count');
        }
        $cm->delete();

        return response()->noContent();
    }

    public function commentReport(Request $r, int $id): JsonResponse
    {
        $this->engage->reportComment($r->user(), EvComment::where('status', 'visible')->findOrFail($id));

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /eventos/fotos/{id}/me-achei {on} */
    public function tag(Request $r, int $id): JsonResponse
    {
        return response()->json(['data' => $this->engage->tag($r->user(), $id, (bool) $r->validate(['on' => ['required', 'boolean']])['on'])]);
    }

    /** GET /eventos/minhas-fotos — fotos em que a pessoa se marcou (só ela vê). */
    public function myPhotos(Request $r): JsonResponse
    {
        $ids = DB::table('ev_photo_tags')->where('user_id', $r->user()->id)->orderByDesc('id')->limit(500)->pluck('ev_media_id');
        $photos = EvMedia::whereIn('id', $ids)->visible()->get()->keyBy('id');
        $covers = EvCoverage::published()->with(['municipality'])->whereIn('id', $photos->pluck('owner_id')->unique())->get()->keyBy('id');

        return response()->json(['data' => $ids->map(fn ($id) => $photos->get($id))->filter(fn ($m) => $m && $covers->has($m->owner_id))->map(fn ($m) => $m->toApiArray() + [
            'me' => true, 'coverage' => ['title' => $covers[$m->owner_id]->title, 'slug' => $covers[$m->owner_id]->slug, 'happened_on' => $covers[$m->owner_id]->happened_on?->toDateString()],
        ])->values()]);
    }
}
