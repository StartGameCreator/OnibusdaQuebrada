<?php

namespace App\Integrations\WhatsApp;

use RuntimeException;

/** Padrão enquanto não houver provedor contratado e testado: não envia nada e diz isso. */
final class UnconfiguredWhatsApp implements WhatsAppGateway
{
    public function name(): string
    {
        return 'none';
    }

    public function configured(): bool
    {
        return false;
    }

    public function sendTemplate(string $toE164, string $template, string $language, array $params): array
    {
        throw new RuntimeException('WhatsApp não configurado.');
    }
}
