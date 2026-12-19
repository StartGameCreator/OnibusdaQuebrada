<?php

namespace App\Http\Controllers\Api\V1\RadioWeb;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\RadioChat\Models\RadioChatMessage;
use App\Domains\RadioChat\Models\RadioChatProfile;
use App\Domains\RadioChat\Models\RadioChatReport;
use App\Domains\RadioChat\Models\RadioChatRoom;
use App\Domains\RadioChat\Services\RadioChatService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Salas de bate-papo públicas do site da rádio. Ler é livre; escrever exige login e apelido. */
class RadioChatController extends Controller
{
    public function __construct(private readonly RadioChatService $chat, private readonly AuditLogger $audit) {}

    /** GET /api/v1/radio-web/chat/rooms */
    public function rooms(): JsonResponse
    {
        $since = now()->subMinutes(15);
        $rooms = RadioChatRoom::where('is_active', true)->orderBy('sort')->orderBy('name')
            ->withCount(['messages as recent_messages' => fn ($q) => $q->where('created_at', '>=', $since)->where('is_hidden', false)])
            ->get(['id', 'slug', 'name', 'description', 'emoji', 'is_locked', 'slow_mode_seconds']);

        return response()->json([
            'data' => $rooms->map(fn ($r) => [...$r->only(['slug', 'name', 'description', 'emoji', 'is_locked', 'slow_mode_seconds']), 'recent_messages' => $r->recent_messages]),
            'meta' => ['min_age' => (int) config('onibus.radio_chat.min_age')],
        ]);
    }

    /** GET /api/v1/radio-web/chat/rooms/{room}/messages?before= */
    public function messages(Request $request, RadioChatRoom $room): JsonResponse
    {
        abort_unless($room->is_active, 404);
        $user = $request->user('sanctum');
        $mod = RadioChatService::isModerator($user);
        $before = $request->integer('before') ?: null;

        $messages = $room->messages()
            ->when($before, fn ($q) => $q->where('id', '<', $before))
            ->with(['profile', 'replyTo.profile'])
            ->orderByDesc('id')->limit((int) config('onibus.radio_chat.history', 60))->get()
            ->reverse()->values()
            ->map(function (RadioChatMessage $m) use ($room, $user, $mod) {
                $m->setRelation('room', $room);

                return $m->toApiArray($user?->id === $m->user_id, $mod);
            });

        return response()->json(['data' => [
            'room' => $room->only(['slug', 'name', 'description', 'emoji', 'is_locked', 'slow_mode_seconds']),
            'messages' => $messages,
            'channel' => 'radio.chat.'.$room->slug,
        ]]);
    }

    /** GET /api/v1/radio-web/chat/me */
    public function me(Request $request): JsonResponse
    {
        $profile = RadioChatProfile::find($request->user()->id);

        return response()->json(['data' => [
            'profile' => $profile?->toApiArray(),
            'is_moderator' => RadioChatService::isModerator($request->user()),
            'min_age' => (int) config('onibus.radio_chat.min_age'),
            'colors' => RadioChatService::colors(),
        ]]);
    }

    /** PUT /api/v1/radio-web/chat/me {nickname, color, accept_rules, confirm_age} */
    public function saveProfile(Request $request): JsonResponse
    {
        $data = $request->validate([
            'nickname' => ['required', 'string', 'max:24'],
            'color' => ['nullable', 'string', 'max:7'],
            'accept_rules' => ['required', 'boolean'],
            'confirm_age' => ['required', 'boolean'],
        ]);
        $profile = $this->chat->saveProfile($request->user(), $data['nickname'], (bool) $data['accept_rules'], (bool) $data['confirm_age'], $data['color'] ?? null);

        return response()->json(['data' => $profile->toApiArray()]);
    }

    /** POST /api/v1/radio-web/chat/rooms/{room}/messages {body, reply_to_id?} */
    public function post(Request $request, RadioChatRoom $room): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:500'], 'reply_to_id' => ['nullable', 'integer']]);
        $message = $this->chat->post($request->user(), $room, $data['body'], $data['reply_to_id'] ?? null);

        return response()->json(['data' => $message->toApiArray(true)], 201);
    }

    /** POST /api/v1/radio-web/chat/messages/{message}/report */
    public function report(Request $request, RadioChatMessage $message): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(RadioChatReport::REASONS)], 'details' => ['nullable', 'string', 'max:300']]);
        $this->chat->report($request->user(), $message, $data['reason'], $data['details'] ?? null);

        return response()->json(['ok' => true, 'message' => 'Denúncia enviada. A moderação vai analisar.'], 201);
    }

    // ── Moderação ───────────────────────────────────────────────────────────

    private function guardModerator(Request $request): void
    {
        abort_unless(RadioChatService::isModerator($request->user()), 403);
    }

    /** GET /api/v1/radio-web/chat/moderation/reports — "menor em risco" primeiro */
    public function reports(Request $request): JsonResponse
    {
        $this->guardModerator($request);
        $rows = RadioChatReport::where('status', 'open')
            ->with(['message.profile', 'message.room'])
            ->orderByRaw("CASE WHEN reason = 'menor_em_risco' THEN 0 ELSE 1 END")->oldest()->limit(200)->get()
            ->groupBy('radio_chat_message_id')
            ->map(fn ($group) => [
                'message' => $group->first()->message?->toApiArray(false, true),
                'reasons' => $group->pluck('reason')->countBy(),
                'details' => $group->pluck('details')->filter()->values(),
                'reported_at' => $group->first()->created_at?->toIso8601ZuluString(),
            ])->values();

        return response()->json(['data' => $rows]);
    }

    /** POST /api/v1/radio-web/chat/moderation/messages/{message} {action, minutes?, reason?} */
    public function moderate(Request $request, RadioChatMessage $message): JsonResponse
    {
        $this->guardModerator($request);
        $data = $request->validate([
            'action' => ['required', Rule::in(['hide', 'restore', 'mute', 'ban', 'unban', 'dismiss'])],
            'minutes' => ['nullable', 'integer', 'between:1,10080'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);
        $this->chat->moderate($request->user(), $message, $data['action'], $data['minutes'] ?? null, $data['reason'] ?? null);

        return response()->json(['ok' => true]);
    }

    // ── Salas (administração da rádio) ─────────────────────────────────────

    /** GET /api/v1/admin/radio/chat-rooms */
    public function adminRooms(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('radio.manage'), 403);

        return response()->json(['data' => RadioChatRoom::orderBy('sort')->get()]);
    }

    /** POST /api/v1/admin/radio/chat-rooms */
    public function storeRoom(Request $request): JsonResponse
    {
        return $this->persistRoom($request, new RadioChatRoom);
    }

    /** PUT /api/v1/admin/radio/chat-rooms/{room} */
    public function updateRoom(Request $request, RadioChatRoom $room): JsonResponse
    {
        return $this->persistRoom($request, $room);
    }

    private function persistRoom(Request $request, RadioChatRoom $room): JsonResponse
    {
        abort_unless($request->user()->hasPermission('radio.manage'), 403);
        $data = $request->validate([
            'slug' => ['required', 'alpha_dash', 'max:60', Rule::unique('radio_chat_rooms', 'slug')->ignore($room->id)],
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'emoji' => ['nullable', 'string', 'max:16'],
            'is_active' => ['sometimes', 'boolean'],
            'is_locked' => ['sometimes', 'boolean'],
            'slow_mode_seconds' => ['required', 'integer', 'between:0,300'],
            'sort' => ['nullable', 'integer', 'between:0,1000'],
        ]);
        $room->fill($data)->save();
        $this->audit->log('radio.chat.room.saved', $room);

        return response()->json(['data' => $room], $room->wasRecentlyCreated ? 201 : 200);
    }

    /** DELETE /api/v1/admin/radio/chat-rooms/{room} — desativa (mantém histórico) */
    public function destroyRoom(Request $request, RadioChatRoom $room): Response
    {
        abort_unless($request->user()->hasPermission('radio.manage'), 403);
        $room->update(['is_active' => false]);
        $this->audit->log('radio.chat.room.disabled', $room);

        return response()->noContent();
    }
}
