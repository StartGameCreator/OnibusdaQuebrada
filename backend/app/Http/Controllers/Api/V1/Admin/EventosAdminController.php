<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Events\Models\EvComment;
use App\Domains\Events\Models\EvCoverage;
use App\Domains\Events\Models\EvEvent;
use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Models\EvPartner;
use App\Domains\Events\Models\EvRemoval;
use App\Domains\Events\Services\EngagementService;
use App\Domains\Events\Services\EventsService;
use App\Domains\Events\Services\EvMediaService;
use App\Domains\Events\Support\EventCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Moderação do Eventos da Quebrada: parceiros, coberturas, agenda, remoções e comentários. */
class EventosAdminController extends Controller
{
    public function __construct(private readonly EventsService $events, private readonly EngagementService $engage, private readonly EvMediaService $media, private readonly AuditLogger $audit) {}

    private function guard(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::SuperAdmin, RoleSlug::NewsEditor, RoleSlug::Moderator), 403);
    }

    /** GET /admin/eventos — filas de moderação. */
    public function overview(Request $r): JsonResponse
    {
        $this->guard($r);

        return response()->json(['data' => [
            'counts' => [
                'partners' => EvPartner::where('status', 'pending')->count(), 'coverages' => EvCoverage::where('status', 'pending')->count(),
                'events' => EvEvent::where('status', 'pending')->count(), 'removals' => EvRemoval::where('status', 'pending')->count(),
                'comments' => EvComment::where(fn ($q) => $q->where('status', 'hidden')->orWhere('reports', '>', 0))->count(),
                'published_coverages' => EvCoverage::where('status', 'published')->count(), 'photos' => EvMedia::where('role', 'photo')->visible()->count(),
                'upcoming_events' => EvEvent::where('status', 'published')->where('starts_at', '>=', now())->count(),
                'webp_saved_bytes' => (int) EvMedia::where('status', 'ready')->selectRaw('COALESCE(SUM(original_bytes - webp_bytes), 0) AS s')->value('s'),
            ],
            'partners' => EvPartner::with(['avatar', 'municipality', 'user:id,name,email'])->where('status', 'pending')->oldest()->limit(50)->get()
                ->map(fn ($p) => $p->card() + ['status' => $p->status, 'email' => $p->user?->email, 'created_at' => $p->created_at?->toIso8601String()]),
            'coverages' => EvCoverage::with(['cover', 'municipality', 'partner'])->where('status', 'pending')->oldest('updated_at')->limit(50)->get()
                ->map(fn ($c) => $c->card() + ['status' => $c->status, 'body' => $c->body, 'video' => $c->video()]),
            'events' => EvEvent::with(['flyer', 'municipality', 'partner'])->where('status', 'pending')->orderBy('starts_at')->limit(50)->get()
                ->map(fn ($e) => $e->card() + ['description' => $e->description, 'ticket_url' => $e->ticket_url, 'address' => $e->address]),
            'removals' => EvRemoval::with('media')->where('status', 'pending')->oldest()->limit(100)->get()->map(fn ($x) => [
                'id' => $x->id, 'reason' => $x->reason, 'reason_label' => EventCatalog::REMOVAL_REASONS[$x->reason] ?? $x->reason, 'name' => $x->name, 'contact' => $x->contact,
                'message' => $x->message, 'created_at' => $x->created_at?->toIso8601String(), 'photo' => $x->media ? $x->media->toApiArray(true) : null,
                'coverage' => $x->media ? EvCoverage::whereKey($x->media->owner_id)->first(['id', 'slug', 'title'])?->only(['id', 'slug', 'title']) : null,
            ]),
            'comments' => EvComment::with(['user:id,name', 'coverage:id,slug,title'])->where(fn ($q) => $q->where('status', 'hidden')->orWhere('reports', '>', 0))->latest('id')->limit(100)->get()
                ->map(fn ($c) => ['id' => $c->id, 'body' => $c->body, 'status' => $c->status, 'reports' => $c->reports, 'user' => $c->user?->name, 'coverage' => $c->coverage?->only(['slug', 'title'])]),
        ]]);
    }

    /** POST /admin/eventos/{tipo}/{id}/decidir {decision, note} — tipo: parceiro | cobertura | evento */
    public function review(Request $r, string $type, int $id): JsonResponse
    {
        $this->guard($r);
        $d = $r->validate(['decision' => ['required', Rule::in(['approve', 'reject', 'suspend', 'unpublish', 'cancel'])], 'note' => ['nullable', 'string', 'max:300'], 'featured' => ['nullable', 'boolean']]);
        $m = match ($type) {
            'parceiro' => EvPartner::findOrFail($id), 'cobertura' => EvCoverage::findOrFail($id), 'evento' => EvEvent::findOrFail($id), default => abort(404)
        };
        $m = $this->events->review($r->user(), $m, $d['decision'], $d['note'] ?? null);
        if (array_key_exists('featured', $d) && ($m instanceof EvCoverage || $m instanceof EvEvent)) {
            $m->update(['featured' => (bool) $d['featured']]);
        }
        $this->audit->log("events.{$type}.{$d['decision']}", $m, ['note' => $d['note'] ?? null], $r->user()->id);

        return response()->json(['data' => ['id' => $m->id, 'status' => $m->status]]);
    }

    /** POST /admin/eventos/remocoes/{id} {decision: remove|restore} */
    public function removal(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $x = EvRemoval::findOrFail($id);
        $decision = $r->validate(['decision' => ['required', Rule::in(['remove', 'restore'])]])['decision'];
        $this->engage->handleRemoval($r->user(), $x, $decision);
        $this->audit->log("events.photo.{$decision}", null, ['removal_id' => $x->id, 'media_id' => $x->ev_media_id, 'reason' => $x->reason], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    /** POST /admin/eventos/comentarios/{id} {status: visible|hidden} */
    public function comment(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $c = EvComment::findOrFail($id);
        $status = $r->validate(['status' => ['required', Rule::in(['visible', 'hidden'])]])['status'];
        if ($status !== $c->status) {
            $status === 'visible' ? $c->coverage?->increment('comments_count') : $c->coverage?->decrement('comments_count');
        }
        $c->update(['status' => $status, 'reports' => $status === 'visible' ? 0 : $c->reports]);

        return response()->json(['data' => ['id' => $c->id, 'status' => $c->status]]);
    }

    /** POST /admin/eventos/fotos/{id}/ocultar {hidden} — tirar/devolver uma foto do ar. */
    public function hidePhoto(Request $r, int $id): JsonResponse
    {
        $this->guard($r);
        $m = EvMedia::findOrFail($id);
        $hidden = (bool) $r->validate(['hidden' => ['required', 'boolean']])['hidden'];
        $m->update($hidden ? ['hidden_at' => now(), 'hidden_reason' => 'moderation'] : ['hidden_at' => null, 'hidden_reason' => null]);
        if ($m->owner_type === 'coverage') {
            $this->media->recount($m->owner_id);
        }
        $this->audit->log($hidden ? 'events.photo.hidden' : 'events.photo.shown', $m, [], $r->user()->id);

        return response()->json(['data' => $m->toApiArray(true)]);
    }
}
