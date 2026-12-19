<?php

namespace App\Http\Controllers\Api\V1\Network;

use App\Domains\Communication\Models\ChatMessage;
use App\Domains\Communication\Models\ChatRoom;
use App\Domains\Communication\Models\MessageReport;
use App\Domains\Communication\Services\MediaStorage;
use App\Domains\Communication\Services\ProfessionalNetworkService;
use App\Domains\Identity\Models\User;
use App\Http\Controllers\Controller;
use App\Support\Security\TurnCredentials;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Rede de comunicação dos profissionais verificados. */
class NetworkController extends Controller
{
    public function __construct(
        private readonly ProfessionalNetworkService $network,
        private readonly MediaStorage $media,
    ) {}

    private function room(Request $request, ChatRoom $room): void
    {
        $this->network->assertVerified($request->user());
        abort_unless($room->memberOf($request->user()->id), 403, 'Você não participa desta conversa.');
    }

    /** GET /api/v1/network/rooms */
    public function rooms(Request $request): JsonResponse
    {
        $this->network->assertVerified($request->user());

        return response()->json(['data' => $this->network->rooms($request->user())]);
    }

    /** GET /api/v1/network/groups — grupos disponíveis (empresa, linha, terminal, cidade, comunicados) */
    public function groups(Request $request): JsonResponse
    {
        $this->network->assertVerified($request->user());

        return response()->json(['data' => $this->network->availableGroups($request->user())]);
    }

    /** POST /api/v1/network/groups/join {scope, scope_id} */
    public function join(Request $request): JsonResponse
    {
        $data = $request->validate(['scope' => ['required', Rule::in(['company', 'official', 'line', 'terminal', 'city'])], 'scope_id' => ['required', 'integer']]);
        $room = $this->network->joinGroup($request->user(), $data['scope'], (int) $data['scope_id']);

        return response()->json(['data' => ['id' => $room->id, 'name' => $room->name]], 201);
    }

    /** DELETE /api/v1/network/rooms/{room}/membership */
    public function leave(Request $request, ChatRoom $room): Response
    {
        $this->room($request, $room);
        $this->network->leaveGroup($request->user(), $room);

        return response()->noContent();
    }

    /** GET /api/v1/network/directory?q= */
    public function directory(Request $request): JsonResponse
    {
        $this->network->assertVerified($request->user());

        return response()->json(['data' => $this->network->directory($request->user(), (string) $request->query('q', ''))]);
    }

    /** POST /api/v1/network/direct/{user} — abre (ou retoma) conversa privada */
    public function direct(Request $request, User $user): JsonResponse
    {
        $room = $this->network->directRoom($request->user(), $user);

        return response()->json(['data' => ['id' => $room->id]], 201);
    }

    /** GET /api/v1/network/rooms/{room}/messages?before_id= — últimas 50 (marca como lidas) */
    public function messages(Request $request, ChatRoom $room): JsonResponse
    {
        $this->room($request, $room);

        $messages = $room->messages()->withTrashed()
            ->when($request->filled('before_id'), fn ($q) => $q->where('id', '<', $request->integer('before_id')))
            ->with(['sender:id,name', 'attachment', 'replyTo.sender:id,name'])
            ->latest('id')->limit(50)->get()->reverse()->values();

        // Confirmação de leitura: em conversa privada, até onde o outro leu
        $otherLastRead = $room->type === 'direct'
            ? (int) $room->members()->where('user_id', '!=', $request->user()->id)->value('last_read_message_id')
            : null;

        if ($messages->isNotEmpty()) {
            $this->network->markRead($request->user(), $room, $messages->last()->id);
        }

        return response()->json([
            'data' => $messages->map(fn (ChatMessage $m) => $m->toApiArray($m->sender_id === $request->user()->id ? $otherLastRead : null)),
            'has_more' => $messages->count() === 50,
        ]);
    }

    /** POST /api/v1/network/rooms/{room}/messages (multipart: body?, file?, duration_s?, reply_to_id?, speed?) */
    public function send(Request $request, ChatRoom $room): JsonResponse
    {
        $this->room($request, $room);
        $data = $request->validate([
            'body' => ['nullable', 'string', 'max:2000', 'required_without:file'],
            'file' => ['nullable', 'file', 'max:51200'],
            'kind' => ['nullable', Rule::in(['image', 'audio', 'video', 'document'])],
            'duration_s' => ['nullable', 'integer', 'min:0', 'max:3600'],
            'reply_to_id' => ['nullable', 'integer'],
            'speed' => ['nullable', 'numeric', 'min:0'],
        ]);

        $attachment = $request->hasFile('file')
            ? $this->media->store($request->file('file'), $request->user(), $data['kind'] ?? null, $data['duration_s'] ?? null)
            : null;

        $msg = $this->network->send($request->user(), $room, $data['body'] ?? null, $attachment, $data['reply_to_id'] ?? null, isset($data['speed']) ? (float) $data['speed'] : null);

        return response()->json(['data' => $msg->load(['sender:id,name', 'attachment'])->toApiArray()], 201);
    }

    /** POST /api/v1/network/rooms/{room}/read {message_id} */
    public function read(Request $request, ChatRoom $room): JsonResponse
    {
        $this->room($request, $room);
        $this->network->markRead($request->user(), $room, (int) $request->validate(['message_id' => ['required', 'integer']])['message_id']);

        return response()->json(['ok' => true]);
    }

    /** PATCH /api/v1/network/rooms/{room}/mute {muted} */
    public function mute(Request $request, ChatRoom $room): JsonResponse
    {
        $this->room($request, $room);
        $room->members()->where('user_id', $request->user()->id)->update(['muted' => $request->boolean('muted')]);

        return response()->json(['ok' => true]);
    }

    /** GET /api/v1/network/search?q= */
    public function search(Request $request): JsonResponse
    {
        $this->network->assertVerified($request->user());
        $q = (string) $request->validate(['q' => ['required', 'string', 'min:2', 'max:60']])['q'];

        return response()->json(['data' => $this->network->search($request->user(), $q)]);
    }

    /** POST /api/v1/network/messages/{message}/report {reason, details?} */
    public function report(Request $request, ChatMessage $message): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', Rule::in(MessageReport::REASONS)], 'details' => ['nullable', 'string', 'max:500']]);
        $this->network->report($request->user(), $message, $data['reason'], $data['details'] ?? null);

        return response()->json(['message' => 'Denúncia enviada à moderação. Obrigado.'], 201);
    }

    /** POST|DELETE /api/v1/network/blocks/{user} */
    public function block(Request $request, User $user): JsonResponse
    {
        $request->isMethod('delete') ? $this->network->unblock($request->user(), $user->id) : $this->network->block($request->user(), $user->id);

        return response()->json(['blocked' => ! $request->isMethod('delete')]);
    }

    /** GET /api/v1/network/rtc-config — servidores ICE para futuras chamadas de voz/vídeo (WebRTC) */
    public function rtcConfig(Request $request): JsonResponse
    {
        $this->network->assertVerified($request->user());
        $cfg = config('services.webrtc');
        $servers = TurnCredentials::iceServers($cfg, (string) $request->user()->id, time());

        return response()->json(['ice_servers' => $servers, 'calls_enabled' => (bool) $cfg['enabled'], 'signaling' => 'Reverb (whisper no canal privado chat.room.{id})']);
    }
}
