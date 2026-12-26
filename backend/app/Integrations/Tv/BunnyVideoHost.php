<?php

namespace App\Integrations\Tv;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Bunny Stream. Documentação lida em 26/12/2026: envio TUS com assinatura, consulta do vídeo, endereços do CDN e avisos
 * (bunny.net/docs/stream/{tus-resumable-uploads,storage-structure,webhooks} e api-reference/stream).
 */
class BunnyVideoHost implements VideoHost
{
    private const API = 'https://video.bunnycdn.com';

    private const GUID = '[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}';

    private function conf(string $k): string
    {
        return trim((string) config("services.bunny_stream.{$k}"));
    }

    public function configured(): bool
    {
        return $this->conf('library_id') !== '' && $this->conf('api_key') !== '' && $this->conf('cdn_host') !== '';
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(self::API."/library/{$this->conf('library_id')}")->withHeaders(['AccessKey' => $this->conf('api_key')])->acceptJson()->timeout(15)->withoutRedirecting();
    }

    public function create(string $title): string
    {
        $code = strtolower((string) $this->http()->post('/videos', ['title' => $title])->throw()->json('guid'));
        if (! preg_match('/^'.self::GUID.'$/', $code)) {
            throw new \RuntimeException('Resposta inesperada do serviço de vídeo.');
        }

        return $code;
    }

    public function ticket(string $code): array
    {
        $expires = now()->addDay()->getTimestamp();
        $library = $this->conf('library_id');

        return ['endpoint' => self::API.'/tusupload', 'expires_at' => $expires, 'headers' => ['AuthorizationSignature' => hash('sha256', $library.$this->conf('api_key').$expires.$code), 'AuthorizationExpire' => (string) $expires, 'LibraryId' => $library, 'VideoId' => $code]];
    }

    public function find(string $code): ?array
    {
        $r = $this->http()->get("/videos/{$code}");
        if ($r->status() === 404) {
            return null;
        }
        $v = $r->throw()->json();
        // 0 criado, 1 enviado, 2 processando, 3 convertendo, 4 pronto, 5 erro, 6 envio falhou, 7 preparando sob demanda, 8 listas prontas
        $status = match ((int) ($v['status'] ?? 0)) {
            0 => 'uploading', 4, 8 => 'ready', 5, 6 => 'failed', default => 'processing'
        };

        return ['status' => $status, 'progress' => max(0, min(100, (int) ($v['encodeProgress'] ?? 0))), 'seconds' => ((int) ($v['length'] ?? 0)) ?: null, 'bytes' => ((int) ($v['storageSize'] ?? 0)) ?: null];
    }

    public function delete(string $code): void
    {
        $r = $this->http()->delete("/videos/{$code}");
        if ($r->status() !== 404) {
            $r->throw();
        }
    }

    public function url(string $code): string
    {
        return "https://{$this->conf('cdn_host')}/{$code}/playlist.m3u8";
    }

    public function codeOf(string $url): ?string
    {
        $host = $this->conf('cdn_host');
        if ($host === '' || strcasecmp((string) parse_url($url, PHP_URL_HOST), $host) !== 0) {
            return null;
        }

        return preg_match('#^https://[^/]+/('.self::GUID.')/playlist\.m3u8$#', $url, $m) ? $m[1] : '';
    }

    public function notice(string $body, array $headers): ?string
    {
        $key = $this->conf('read_key');
        if ($key === '' || ($headers['version'] ?? '') !== 'v1' || ($headers['algorithm'] ?? '') !== 'hmac-sha256' || ! hash_equals(hash_hmac('sha256', $body, $key), (string) ($headers['signature'] ?? ''))) {
            return null;
        }
        $d = json_decode($body, true);

        return is_array($d) && (string) ($d['VideoLibraryId'] ?? '') === $this->conf('library_id') && is_string($d['VideoGuid'] ?? null) ? strtolower($d['VideoGuid']) : null;
    }
}
