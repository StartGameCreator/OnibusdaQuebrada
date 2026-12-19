<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Carangos\Models\CarAdvertiser;
use App\Domains\Carangos\Models\CarEvent;
use App\Domains\Carangos\Models\CarEventReport;
use App\Domains\Carangos\Models\CarListing;
use App\Domains\Carangos\Models\CarReport;
use App\Domains\Carangos\Services\CarEventService;
use App\Domains\Carangos\Services\CarListingService;
use App\Domains\Carangos\Services\CarSearchService;
use App\Domains\Identity\Enums\RoleSlug;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Moderação do Carangos: fila de análise, denúncias, conferência de CNPJ e suspensão. */
class CarangosModerationController extends Controller
{
    public function __construct(private readonly CarListingService $listings, private readonly AuditLogger $audit, private readonly CarEventService $events) {}

    private function authorizeMod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
    }

    public function queue(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $status = $r->validate(['status' => ['nullable', Rule::in(['review', 'published', 'rejected', 'paused', 'sold', 'expired'])]])['status'] ?? 'review';
        $rows = CarListing::where('status', $status)->with(CarSearchService::WITH)->orderBy('updated_at', $status === 'review' ? 'asc' : 'desc')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($l) => [
            ...$l->card(),
            'status' => $l->status,
            'description' => $l->description,
            'review_reasons' => $l->review_reasons ?? [],
            'history' => $l->history ?? [],
            'plate_final' => $l->plate_final,
            'plate_repeated' => $l->plate_hash ? CarListing::where('plate_hash', $l->plate_hash)->where('id', '!=', $l->id)->count() : 0,
            'median_cents' => $this->listings->medianFor($l),
            'photos' => $l->photos->map->toApiArray()->values(),
            'advertiser' => $l->advertiser ? [...$l->advertiser->publicCard(), 'cnpj' => $l->advertiser->cnpj, 'suspended' => (bool) $l->advertiser->suspended_at] : null,
            'reports' => CarReport::where('car_listing_id', $l->id)->where('status', 'open')->count(),
            'featured_until' => $l->featured_until?->toIso8601String(),
        ])]);
    }

    public function decide(Request $r, CarListing $listing): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject', 'feature'])], 'reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'], 'days' => ['nullable', 'integer', 'min:0', 'max:90']]);
        $l = match ($d['action']) {
            'approve' => $this->listings->approve($r->user(), $listing),
            'reject' => $this->listings->reject($r->user(), $listing, $d['reason']),
            'feature' => $this->listings->feature($r->user(), $listing, ($d['days'] ?? 0) ?: null),
        };

        return response()->json(['data' => ['id' => $l->id, 'status' => $l->status, 'featured_until' => $l->featured_until?->toIso8601String()]]);
    }

    public function reports(Request $r): JsonResponse
    {
        $this->authorizeMod($r);

        return response()->json(['data' => CarReport::where('status', 'open')->latest()->limit(200)->get()
            ->map(fn ($x) => [...$x->only(['id', 'car_listing_id', 'reason', 'details', 'created_at']), 'title' => CarListing::whereKey($x->car_listing_id)->value('title')])]);
    }

    public function resolveReport(Request $r, CarReport $report): Response
    {
        $this->authorizeMod($r);
        $report->update(['status' => 'resolved']);

        return response()->noContent();
    }

    /** Revendas aguardando conferência de CNPJ. */
    public function dealers(Request $r): JsonResponse
    {
        $this->authorizeMod($r);

        return response()->json(['data' => CarAdvertiser::where('kind', 'dealer')->whereNull('cnpj_verified_at')->latest('updated_at')->limit(100)->get()
            ->map(fn ($a) => [...$a->publicCard(), 'cnpj' => $a->cnpj, 'address_full' => $a->address, 'suspended' => (bool) $a->suspended_at])]);
    }

    public function advertiser(Request $r, int $userId): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['verify_cnpj' => ['nullable', 'boolean'], 'suspend' => ['nullable', 'boolean'], 'reason' => ['nullable', 'string', 'max:255']]);
        $a = CarAdvertiser::findOrFail($userId);
        if (array_key_exists('verify_cnpj', $d)) {
            $a->cnpj_verified_at = $d['verify_cnpj'] && $a->kind === 'dealer' && $a->cnpj ? now() : null;
        }
        if (array_key_exists('suspend', $d)) {
            $a->suspended_at = $d['suspend'] ? now() : null;
            $a->suspended_reason = $d['suspend'] ? Str::limit((string) ($d['reason'] ?? ''), 255, '') : null;
            if ($d['suspend']) {
                CarListing::where('user_id', $userId)->whereIn('status', ['published', 'review'])->update(['status' => 'paused', 'featured_until' => null]);
            }
        }
        $a->save();
        $this->audit->log('carangos.advertiser_updated', $a, $d, $r->user()->id);

        return response()->json(['data' => [...$a->publicCard(), 'suspended' => (bool) $a->suspended_at]]);
    }

    // Agenda dos Antigos

    public function events(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $status = $r->validate(['status' => ['nullable', Rule::in(['pending', 'published', 'rejected', 'cancelled'])]])['status'] ?? 'pending';
        $rows = CarEvent::where('status', $status)->with(CarEventService::WITH)->orderBy($status === 'pending' ? 'created_at' : 'starts_at', $status === 'pending' ? 'asc' : 'desc')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($e) => [
            ...$e->card(),
            'body' => $e->body, 'address' => $e->address, 'organizer_url' => $e->organizer_url, 'user_id' => $e->user_id,
            'photos' => $e->photos->map->toApiArray()->values(),
            'reports' => CarEventReport::where('car_event_id', $e->id)->where('status', 'open')->count(),
            'featured_until' => $e->featured_until?->toIso8601String(),
        ])]);
    }

    public function decideEvent(Request $r, CarEvent $event): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject', 'feature'])], 'reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'], 'days' => ['nullable', 'integer', 'min:0', 'max:60']]);
        $e = match ($d['action']) {
            'approve' => $this->events->approve($r->user(), $event),
            'reject' => $this->events->reject($r->user(), $event, $d['reason']),
            'feature' => $this->events->feature($r->user(), $event, ($d['days'] ?? 0) ?: null),
        };
        Cache::forget('carangos:events:feed');

        return response()->json(['data' => ['id' => $e->id, 'status' => $e->status, 'featured_until' => $e->featured_until?->toIso8601String()]]);
    }

    public function eventReports(Request $r): JsonResponse
    {
        $this->authorizeMod($r);

        return response()->json(['data' => CarEventReport::where('status', 'open')->latest()->limit(200)->get()
            ->map(fn ($x) => [...$x->only(['id', 'car_event_id', 'reason', 'details', 'created_at']), 'title' => CarEvent::whereKey($x->car_event_id)->value('title')])]);
    }

    public function resolveEventReport(Request $r, CarEventReport $report): Response
    {
        $this->authorizeMod($r);
        $report->update(['status' => 'resolved']);

        return response()->noContent();
    }
}
