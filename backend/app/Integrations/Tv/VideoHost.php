<?php

namespace App\Integrations\Tv;

/** Serviço externo que recebe o arquivo do navegador, prepara as qualidades e entrega em HLS. O arquivo nunca passa pelo nosso servidor. */
interface VideoHost
{
    /** Tem tudo o que precisa para receber vídeo? */
    public function configured(): bool;

    /** Abre o lugar do vídeo no serviço e devolve o código dele. */
    public function create(string $title): string;

    /**
     * Autorização de envio direto do navegador, só para este vídeo e com prazo. Nunca traz a chave da conta.
     *
     * @return array{endpoint: string, headers: array<string, string>, expires_at: int}
     */
    public function ticket(string $code): array;

    /**
     * Situação no serviço; null = o vídeo não existe mais lá.
     *
     * @return array{status: 'uploading'|'processing'|'ready'|'failed', progress: int, seconds: ?int, bytes: ?int}|null
     */
    public function find(string $code): ?array;

    public function delete(string $code): void;

    /** Endereço HLS do vídeo. */
    public function url(string $code): string;

    /** Código do vídeo quando o endereço é deste serviço; '' quando é do domínio dele, mas não é um vídeo. */
    public function codeOf(string $url): ?string;

    /** Confere a assinatura do aviso e devolve o código do vídeo; null = aviso inválido. */
    public function notice(string $body, array $headers): ?string;
}
