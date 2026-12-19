<?php

namespace App\Integrations\WhatsApp;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * WhatsApp Cloud API (Meta), envio de modelo aprovado (ADR-071). Conforme a documentação oficial consultada em 14/12/2026:
 * POST https://graph.facebook.com/{versão}/{PHONE_NUMBER_ID}/messages, Authorization: Bearer {token},
 * corpo messaging_product=whatsapp, type=template, template{name, language{code, policy=deterministic}, components[body.parameters[text]]};
 * a resposta traz messages[0].id (wamid). Só envia para quem consentiu (o chamador garante). NÃO TESTADO com conta real.
 */
final class MetaCloudWhatsApp implements WhatsAppGateway
{
    public function __construct(private readonly array $cfg) {}

    public function name(): string
    {
        return 'meta_cloud';
    }

    public function configured(): bool
    {
        return ! empty($this->cfg['token']) && ! empty($this->cfg['phone_number_id']);
    }

    /** Corpo da requisição (público e puro para teste). */
    public static function payload(string $toE164, string $template, string $language, array $params): array
    {
        $body = ['messaging_product' => 'whatsapp', 'recipient_type' => 'individual', 'to' => ltrim($toE164, '+'), 'type' => 'template',
            'template' => ['name' => $template, 'language' => ['code' => $language, 'policy' => 'deterministic']]];
        if ($params) {
            $body['template']['components'] = [['type' => 'body', 'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => mb_substr((string) $p, 0, 1024)], array_values($params))]];
        }

        return $body;
    }

    public function sendTemplate(string $toE164, string $template, string $language, array $params): array
    {
        if (! $this->configured()) {
            throw new RuntimeException('WhatsApp não configurado.');
        }
        $url = sprintf('https://graph.facebook.com/%s/%s/messages', $this->cfg['version'] ?? 'v23.0', rawurlencode((string) $this->cfg['phone_number_id']));
        $res = Http::withToken((string) $this->cfg['token'])->acceptJson()->timeout(15)->post($url, self::payload($toE164, $template, $language, $params));
        $id = $res->json('messages.0.id');
        if (! $res->successful() || ! $id) {
            throw new RuntimeException('WhatsApp recusou: '.mb_substr((string) ($res->json('error.message') ?? $res->status()), 0, 200));
        }

        return ['id' => (string) $id];
    }
}
