<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Communication\Models\MessageReport;
use App\Domains\Communication\Services\ProfessionalNetworkService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Moderação da rede de profissionais: denúncias, remoção de mensagens e suspensão. */
class ChatModerationController extends Controller
{
    public function __construct(private readonly ProfessionalNetworkService $network) {}

    /** GET /api/v1/admin/chat-reports?status=open */
    public function index(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.moderate'), 403);

        $reports = MessageReport::where('status', $request->query('status', 'open'))
            ->with(['message.sender:id,name', 'message.attachment', 'reporter:id,name'])
            ->latest()->paginate(50);

        return response()->json([
            'data' => collect($reports->items())->map(fn (MessageReport $r) => [
                'id' => $r->id,
                'reason' => $r->reason,
                'details' => $r->details,
                'status' => $r->status,
                'reporter' => $r->reporter?->name,
                'created_at' => $r->created_at->toIso8601ZuluString(),
                'message' => $r->message ? [
                    ...$r->message->toApiArray(),
                    'original_body' => $r->message->body, // moderação vê o conteúdo original
                    'reports_count' => MessageReport::where('chat_message_id', $r->chat_message_id)->count(),
                ] : null,
            ]),
            'meta' => ['total' => $reports->total()],
        ]);
    }

    /** PATCH /api/v1/admin/chat-reports/{report} {action: remove|dismiss, suspend_days?} */
    public function update(Request $request, MessageReport $report): JsonResponse
    {
        abort_unless($request->user()->hasPermission('occurrences.moderate'), 403);
        $data = $request->validate(['action' => ['required', Rule::in(['remove', 'dismiss'])], 'suspend_days' => ['nullable', 'integer', 'between:0,90']]);
        $this->network->moderate($request->user(), $report, $data['action'], (int) ($data['suspend_days'] ?? 0));

        return response()->json(['ok' => true]);
    }
}
