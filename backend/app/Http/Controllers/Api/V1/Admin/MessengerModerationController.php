<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Messenger\Models\MessengerProfile;
use App\Domains\Messenger\Models\MessengerReport;
use App\Domains\Messenger\Services\MessengerService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Denúncias do Messenger: a moderação vê só o trecho denunciado, nunca as conversas inteiras. */
class MessengerModerationController extends Controller
{
    public function __construct(private readonly MessengerService $m) {}

    private function authorizeMod(Request $r): void
    {
        abort_unless($r->user()->hasRole(RoleSlug::Moderator, RoleSlug::SuperAdmin), 403);
    }

    public function index(Request $r): JsonResponse
    {
        $this->authorizeMod($r);
        $status = $r->validate(['status' => ['nullable', Rule::in(['open', 'dismissed', 'actioned'])]])['status'] ?? 'open';
        $rows = MessengerReport::where('status', $status)->orderByRaw("case when reason = 'minor_safety' then 0 else 1 end")->latest()->limit(100)->get();
        $profiles = MessengerProfile::whereIn('user_id', $rows->pluck('reporter_id')->merge($rows->pluck('reported_user_id')))->get()->keyBy('user_id');

        return response()->json(['data' => $rows->map(fn ($x) => [
            'id' => $x->id, 'reason' => $x->reason, 'details' => $x->details, 'status' => $x->status, 'resolution' => $x->resolution,
            'created_at' => $x->created_at?->toIso8601String(),
            'reporter' => ['user_id' => $x->reporter_id, 'name' => $profiles[$x->reporter_id]?->display_name],
            'reported' => ['user_id' => $x->reported_user_id, 'name' => $profiles[$x->reported_user_id]?->display_name, 'age_band' => $profiles[$x->reported_user_id]?->age_band, 'banned' => (bool) $profiles[$x->reported_user_id]?->banned_at,
                'reports_total' => MessengerReport::where('reported_user_id', $x->reported_user_id)->count()],
            'reported_message_id' => $x->messenger_message_id,
            'evidence' => $x->evidence,
        ])]);
    }

    public function resolve(Request $r, MessengerReport $report): JsonResponse
    {
        $this->authorizeMod($r);
        $d = $r->validate(['action' => ['required', Rule::in(['dismiss', 'warn', 'ban'])], 'note' => ['nullable', 'string', 'max:255']]);

        return response()->json(['data' => $this->m->resolveReport($r->user(), $report, $d['action'], $d['note'] ?? null)->only(['id', 'status', 'resolution'])]);
    }

    public function unban(Request $r, int $userId): Response
    {
        $this->authorizeMod($r);
        $this->m->unban($r->user(), $userId);

        return response()->noContent();
    }
}
