<?php

namespace App\Domains\Pros\Services;

use App\Domains\Messenger\Events\MessengerEvent;

/** Avisos em tempo real (canal privado user.{id}) do Profissionais. Falha de envio não quebra a ação. */
class ProNotifier
{
    public function send(string $name, array $payload, array $userIds): void
    {
        $ids = array_values(array_unique(array_filter($userIds)));
        foreach (array_chunk($ids, (int) config('onibus.pros.notify_chunk', 500)) as $chunk) {
            rescue(fn () => event(new MessengerEvent("pros.{$name}", $payload, $chunk)), report: false);
        }
    }
}
