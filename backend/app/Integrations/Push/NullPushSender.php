<?php

namespace App\Integrations\Push;

/** Sem chaves VAPID: não envia push. As notificações continuam na caixa do app (app_notifications). */
final class NullPushSender implements PushSender
{
    public function isEnabled(): bool
    {
        return false;
    }

    public function send(iterable $subscriptions, string $title, string $body, string $url = '/'): void
    {
        // intencionalmente vazio
    }
}
