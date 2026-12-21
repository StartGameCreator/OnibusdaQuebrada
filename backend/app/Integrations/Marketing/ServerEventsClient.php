<?php

namespace App\Integrations\Marketing;

/**
 * Envio de eventos pelo servidor às plataformas de anúncio (Meta Conversions API, TikTok Events API, GA4
 * Measurement Protocol). Nesta fase só o teste de conexão do painel usa isto, sempre com código de evento de teste
 * e sem dado pessoal. Ligar eventos reais (cadastro, pedido, contato) fica em docs/PENDENCIAS.md (ADR-089).
 */
interface ServerEventsClient
{
    /** @return array{ok: bool, message: string} */
    public function test(string $provider): array;
}
