<?php

namespace App\Integrations\Push;

use App\Domains\Notification\Models\PushSubscription;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;
use Throwable;

/**
 * Web Push com VAPID (pacote minishlink/web-push). PENDENTE de teste real: exige chaves VAPID
 * (WEBPUSH_VAPID_PUBLIC_KEY/PRIVATE_KEY) e HTTPS. Assinaturas expiradas (404/410) são removidas.
 */
final class WebPushSender implements PushSender
{
    public function __construct(private readonly array $vapid) {}

    public function isEnabled(): bool
    {
        return true;
    }

    public function send(iterable $subscriptions, string $title, string $body, string $url = '/'): void
    {
        try {
            $push = new WebPush(['VAPID' => $this->vapid]);
            $payload = json_encode(['title' => $title, 'body' => $body, 'url' => $url]);

            foreach ($subscriptions as $s) {
                $push->queueNotification(Subscription::create([
                    'endpoint' => $s->endpoint,
                    'publicKey' => $s->public_key,
                    'authToken' => $s->auth_token,
                ]), $payload);
            }

            foreach ($push->flush() as $report) {
                $endpoint = $report->getRequest()->getUri()->__toString();
                if ($report->isSubscriptionExpired()) {
                    PushSubscription::where('endpoint', $endpoint)->delete();
                } elseif ($report->isSuccess()) {
                    PushSubscription::where('endpoint', $endpoint)->update(['last_used_at' => now()]);
                }
            }
        } catch (Throwable $e) {
            Log::warning('Falha no Web Push', ['error' => $e->getMessage()]);
        }
    }
}
