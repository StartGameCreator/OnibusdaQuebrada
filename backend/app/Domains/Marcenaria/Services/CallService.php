<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Models\Conversation;
use App\Domains\Marcenaria\Models\Message;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Support\Security\TurnCredentials;
use Illuminate\Support\Facades\Cache;

/**
 * Chamadas de voz e vídeo na conversa do Marceneiros (ADR-071), ponto a ponto por WebRTC.
 * O servidor só repassa a sinalização (toque, aceite, oferta/resposta SDP, candidatos ICE, encerrar) pelo canal
 * privado user.{id} — nada de áudio/vídeo passa por aqui nem é gravado. Fica desligado sem WEBRTC_ENABLED.
 */
class CallService
{
    public const ACTIONS = ['ring', 'accept', 'decline', 'offer', 'answer', 'ice', 'hangup'];

    public function __construct(private readonly McNotifier $notify, private readonly WorkshopAccess $access) {}

    public function config(User $u): array
    {
        $cfg = (array) config('services.webrtc');

        return ['enabled' => (bool) ($cfg['enabled'] ?? false), 'ice_servers' => TurnCredentials::iceServers($cfg, (string) $u->id, time())];
    }

    public function signal(Conversation $c, User $u, string $side, array $d): void
    {
        if (! config('services.webrtc.enabled')) {
            throw new TrackingException('calls_disabled', 'As chamadas ainda não estão ligadas na plataforma.', 422);
        }
        $action = $d['action'];
        $callId = (string) $d['call_id'];
        $payload = ['conversation_id' => $c->id, 'workshop_id' => $c->workshop_id, 'customer_user_id' => $c->customer_user_id, 'call_id' => $callId, 'action' => $action,
            'from_user_id' => $u->id, 'from_side' => $side, 'from_name' => $side === 'workshop' ? ($c->workshop?->trade_name ?? $u->name) : $u->name, 'video' => (bool) ($d['video'] ?? false)];
        if (in_array($action, ['offer', 'answer'], true)) {
            $payload['sdp'] = (string) ($d['sdp'] ?? '');
        }
        if ($action === 'ice') {
            $payload['candidate'] = $d['candidate'] ?? null;
        }
        if (isset($d['to_user_id'])) {
            $payload['to_user_id'] = (int) $d['to_user_id'];
        }
        $everyone = array_merge([$c->customer_user_id], $this->access->notifyIds((int) $c->workshop_id, 'chat'));
        $to = array_values(array_diff(array_unique(array_filter($everyone)), [$u->id]));
        $this->notify->send('mc.call', $payload, $to);

        // registro na conversa, uma vez por chamada (sem conteúdo, só tipo e duração)
        if ($action === 'hangup' && ($secs = (int) ($d['duration_s'] ?? 0)) > 0 && Cache::add("mc:call:{$callId}:logged", 1, 3600)) {
            $min = max(1, (int) round($secs / 60));
            Message::create(['conversation_id' => $c->id, 'sender_user_id' => $u->id, 'sender_side' => $side, 'kind' => 'system',
                'body' => ($d['video'] ?? false ? 'Chamada de vídeo' : 'Chamada de voz')." · {$min} min"]);
            $c->update(['last_message_at' => now()]);
        }
    }

    public static function rules(): array
    {
        return ['action' => ['required', 'in:'.implode(',', self::ACTIONS)], 'call_id' => ['required', 'string', 'regex:/^[A-Za-z0-9-]{8,64}$/'], 'video' => ['nullable', 'boolean'],
            'sdp' => ['required_if:action,offer,answer', 'nullable', 'string', 'max:20000'], 'candidate' => ['required_if:action,ice', 'nullable', 'array'],
            'candidate.candidate' => ['nullable', 'string', 'max:2000'], 'candidate.sdpMid' => ['nullable', 'string', 'max:40'], 'candidate.sdpMLineIndex' => ['nullable', 'integer', 'min:0', 'max:20'],
            'to_user_id' => ['nullable', 'integer'], 'duration_s' => ['nullable', 'integer', 'min:0', 'max:86400']];
    }
}
