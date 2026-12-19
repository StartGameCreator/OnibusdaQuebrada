<?php

namespace App\Domains\Marcenaria\Services;

use App\Domains\Messenger\Events\MessengerEvent;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Avisos em tempo real pelo canal user.{id} (eventos mc.*). Falha no WebSocket não derruba a ação. */
class McNotifier
{
    public function send(string $event, array $payload, array $userIds): void
    {
        $ids = array_values(array_unique(array_filter($userIds)));
        if (! $ids) {
            return;
        }
        try {
            event(new MessengerEvent($event, $payload, $ids));
        } catch (Throwable $e) {
            Log::warning('marcenaria.notify', ['event' => $event, 'e' => $e->getMessage()]);
        }
        // WhatsApp só com provedor configurado + consentimento + modelo aprovado (ADR-069)
        app(WhatsAppNotifier::class)->queue($event, $payload, $ids);
    }
}
