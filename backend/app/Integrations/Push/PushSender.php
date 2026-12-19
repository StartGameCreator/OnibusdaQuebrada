<?php

namespace App\Integrations\Push;

use App\Domains\Notification\Models\PushSubscription;

/** Envio de notificações Web Push. Implementações: WebPushSender (VAPID) ou NullPushSender. */
interface PushSender
{
    public function isEnabled(): bool;

    /** @param iterable<PushSubscription> $subscriptions */
    public function send(iterable $subscriptions, string $title, string $body, string $url = '/'): void;
}
