<?php

namespace App\Integrations\WhatsApp;

/**
 * Envio de WhatsApp por API oficial autorizada (seção 22 do prompt: "prepare integração futura").
 * Mensagem iniciada pela empresa só por modelo (template) aprovado no provedor; nada de texto livre.
 * Nenhum provedor está implementado: o único conector existente é o "não configurado".
 */
interface WhatsAppGateway
{
    public function name(): string;

    public function configured(): bool;

    /**
     * @param  string  $toE164  telefone no formato +5511999999999
     * @param  list<string>  $params  variáveis do modelo, na ordem
     * @return array{id: string}
     */
    public function sendTemplate(string $toE164, string $template, string $language, array $params): array;
}
