<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\RealEstate\Models\Property;
use App\Domains\RealEstate\Models\PropertyAdvertiser;
use App\Domains\RealEstate\Models\PropertyReport;
use App\Domains\RealEstate\Services\ListingService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Moderação do portal de imóveis (moderador, comercial e superadmin). */
class RealEstateModerationController extends Controller
{
    public function __construct(private readonly ListingService $listings) {}

    private function authorizeMod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
    }

    public function index(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $status = $r->validate(['status' => ['nullable', Rule::in(['pending', 'published', 'rejected', 'paused', 'expired', 'closed'])]])['status'] ?? 'pending';
        $rows = Property::where('status', $status)->with(['photos', 'municipality:id,name,uf', 'region:id,name', 'advertiser'])
            ->orderBy($status === 'pending' ? 'submitted_at' : 'updated_at', $status === 'pending' ? 'asc' : 'desc')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($p) => [
            ...$p->card(),
            'status' => $p->status,
            'description' => $p->description,
            'photos' => $p->photos->map->toApiArray()->values(),
            'address' => trim(implode(', ', array_filter([$p->street, $p->number, $p->neighborhood]))),
            'advertiser' => $p->advertiser ? [...$p->advertiser->publicCard(), 'user_id' => $p->user_id, 'suspended' => (bool) $p->advertiser->suspended_at] : null,
            'reports' => PropertyReport::where('property_id', $p->id)->where('status', 'open')->count(),
            'submitted_at' => $p->submitted_at?->toIso8601String(),
            'featured_until' => $p->featured_until?->toIso8601String(),
        ])]);
    }

    public function decide(Request $r, Property $property): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'reject', 'feature'])], 'reason' => ['required_if:action,reject', 'nullable', 'string', 'max:255'], 'days' => ['nullable', 'integer', 'min:0', 'max:90']]);
        $p = match ($d['action']) {
            'approve' => $this->listings->approve($r->user(), $property),
            'reject' => $this->listings->reject($r->user(), $property, $d['reason']),
            'feature' => $this->listings->feature($r->user(), $property, $d['days'] ?: null),
        };

        return response()->json(['data' => ['id' => $p->id, 'status' => $p->status, 'featured_until' => $p->featured_until?->toIso8601String()]]);
    }

    public function reports(Request $r): JsonResponse
    {
        $this->authorizeMod($r);

        return response()->json(['data' => PropertyReport::where('status', 'open')->latest()->limit(200)->get()
            ->map(fn ($x) => [...$x->only(['id', 'property_id', 'reason', 'details', 'created_at']), 'title' => Property::whereKey($x->property_id)->value('title')])]);
    }

    public function resolveReport(Request $r, PropertyReport $report): Response
    {
        $this->authorizeMod($r);
        $report->update(['status' => 'resolved']);

        return response()->noContent();
    }

    public function advertiser(Request $r, int $userId): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['verify_creci' => ['nullable', 'boolean'], 'suspend' => ['nullable', 'boolean']]);
        $a = PropertyAdvertiser::findOrFail($userId);
        if (array_key_exists('verify_creci', $d)) {
            $a->creci_verified_at = $d['verify_creci'] && $a->creci ? now() : null;
        }
        if (array_key_exists('suspend', $d)) {
            $a->suspended_at = $d['suspend'] ? now() : null;
            if ($d['suspend']) {
                Property::where('user_id', $userId)->where('status', 'published')->update(['status' => 'paused']);
            }
        }
        $a->save();

        return response()->json(['data' => [...$a->publicCard(), 'suspended' => (bool) $a->suspended_at]]);
    }
}
