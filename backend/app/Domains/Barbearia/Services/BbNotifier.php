<?php

namespace App\Domains\Barbearia\Services;

use App\Domains\Barbearia\Models\Notice;
use App\Domains\Messenger\Events\MessengerEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Avisos do Barbeiros: tempo real (canal user.{id}, eventos bb.*) e caixa de avisos no site. Falha no WebSocket não derruba a ação. */
class BbNotifier
{
    public function live(string $event, array $payload, array $userIds): void
    {
        $ids = array_values(array_unique(array_filter($userIds)));
        if (! $ids) {
            return;
        }
        try {
            event(new MessengerEvent($event, $payload, $ids));
        } catch (Throwable $e) {
            Log::warning('barbearia.notify', ['event' => $event, 'e' => $e->getMessage()]);
        }
    }

    /** Aviso guardado na caixa da pessoa (e em tempo real). */
    public function notice(int $userId, string $kind, string $title, string $body, ?string $link = null, ?int $shopId = null): void
    {
        Notice::create(['user_id' => $userId, 'shop_id' => $shopId, 'kind' => $kind, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 600),
            'link' => $link, 'created_at' => now()]);
        $this->live('bb.notice', ['kind' => $kind, 'title' => $title], [$userId]);
    }
}
