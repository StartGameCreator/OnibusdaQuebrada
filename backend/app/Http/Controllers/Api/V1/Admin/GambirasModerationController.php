<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Gambiras\Models\GambiraListing;
use App\Domains\Gambiras\Models\GambiraProfile;
use App\Domains\Gambiras\Models\GambiraReport;
use App\Domains\Gambiras\Services\GambiraListingService;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Administration\Services\AuditLogger;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Moderação do Gambiras: fila de análise, denúncias (com trecho do chat), tirar do ar, suspender, destaque. */
class GambirasModerationController extends Controller
{
    public function __construct(private readonly GambiraListingService $listings, private readonly AuditLogger $audit) {}

    private function authorizeMod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::CommercialManager, RoleSlug::SuperAdmin), 403);
    }

    public function queue(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $rows = GambiraListing::where('status', 'review')->with(['photos', 'category', 'municipality:id,name,uf', 'region:id,name', 'seller'])->oldest('updated_at')->limit(100)->get();

        return response()->json(['data' => $rows->map(fn ($l) => [...$l->card(), 'description' => $l->description, 'review_reasons' => $l->review_reasons, 'photos' => $l->photos->map->toApiArray()->values(), 'seller' => $l->seller?->card()])]);
    }

    public function decide(Request $r, GambiraListing $listing): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['approve', 'remove', 'feature'])], 'reason' => ['required_if:action,remove', 'nullable', 'string', 'max:255'], 'days' => ['nullable', 'integer', 'min:0', 'max:30']]);
        $l = match ($d['action']) {
            'approve' => $this->listings->approve($r->user(), $listing),
            'remove' => $this->listings->takeDown($r->user(), $listing, $d['reason']),
            'feature' => tap($listing)->update(['featured_until' => ($d['days'] ?? 0) ? now()->addDays($d['days']) : null]),
        };

        return response()->json(['data' => ['id' => $l->id, 'status' => $l->status]]);
    }

    public function reports(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $rows = GambiraReport::where('status', 'open')->orderByRaw("case when reason in ('scam','prohibited') then 0 else 1 end")->latest()->limit(100)->get();
        $names = GambiraProfile::whereIn('user_id', $rows->pluck('reported_user_id')->filter())->get()->keyBy('user_id');

        return response()->json(['data' => $rows->map(fn ($x) => [
            ...$x->only(['id', 'reason', 'details', 'evidence', 'gambira_listing_id', 'gambira_chat_id', 'created_at']),
            'listing_title' => GambiraListing::whereKey($x->gambira_listing_id)->value('title'),
            'reported' => $x->reported_user_id ? ['user_id' => $x->reported_user_id, 'name' => $names[$x->reported_user_id]?->display_name, 'banned' => (bool) $names[$x->reported_user_id]?->banned_at, 'reports_total' => GambiraReport::where('reported_user_id', $x->reported_user_id)->count()] : null,
        ])]);
    }

    public function resolveReport(Request $r, GambiraReport $report): Response
    {
        $this->authorizeMod($r);
        $report->update(['status' => 'resolved']);

        return response()->noContent();
    }

    public function ban(Request $r, int $userId): Response
    {
        $this->authorizeMod($r);
        $d = $r->validate(['banned' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:255']]);
        GambiraProfile::whereKey($userId)->update(['banned_at' => $d['banned'] ? now() : null, 'ban_reason' => $d['reason'] ?? null]);
        if ($d['banned']) {
            GambiraListing::where('user_id', $userId)->whereIn('status', ['active', 'review'])->update(['status' => 'removed', 'removed_reason' => 'conta suspensa']);
        }
        $this->audit->log($d['banned'] ? 'gambiras.user_banned' : 'gambiras.user_unbanned', null, ['user_id' => $userId, 'reason' => $d['reason'] ?? null], $r->user()->id);

        return response()->noContent();
    }
}
