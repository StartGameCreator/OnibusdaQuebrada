<?php

namespace App\Domains\Tv\Engine;

/** Leitura e conferência do endereço de um arquivo ou lista de vídeo (PHP puro). YouTube é lido pelo VideoEmbed. */
final class Source
{
    /** Domínio completo, sem IP, porta ou nome interno. */
    public static function host(string $v): ?string
    {
        $v = strtolower(trim($v));
        $v = (string) preg_replace('#^https?://#', '', $v);
        $v = explode('/', $v)[0];

        return preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $v) && ! preg_match('/\.(local|localhost|internal|lan|home|corp|test)$/', $v) ? $v : null;
    }

    /** @param string[] $hosts domínios liberados; vale o próprio domínio e os subdomínios dele */
    public static function allowed(string $host, array $hosts): bool
    {
        foreach ($hosts as $h) {
            if ($host === $h || str_ends_with($host, ".{$h}")) {
                return true;
            }
        }

        return false;
    }

    /** @return array{provider: string, ref: string} */
    public static function file(string $url, array $hosts): array
    {
        $url = trim($url);
        $p = parse_url($url);
        if (! $p || strtolower($p['scheme'] ?? '') !== 'https' || empty($p['host']) || isset($p['user']) || isset($p['port']) || preg_match('/[\s<>"\'\\\\]/', $url)) {
            throw new TvError('invalid_url', 'Use um endereço completo que comece com https://.');
        }
        $ext = strtolower(pathinfo($p['path'] ?? '', PATHINFO_EXTENSION));
        $provider = match ($ext) {
            'm3u8' => 'hls',
            'mp4', 'm4v' => 'mp4',
            default => throw new TvError('unsupported_source', 'Fonte não aceita. Use um link do YouTube, um arquivo .mp4 ou uma lista HLS (.m3u8).'),
        };
        $host = self::host($p['host']);
        if ($host === null || ! self::allowed($host, $hosts)) {
            throw new TvError('host_not_allowed', "O domínio {$p['host']} não está liberado para vídeo. O superadministrador libera em Configurações da TV.");
        }

        return ['provider' => $provider, 'ref' => $url];
    }

    /**
     * Lista HLS: 'live' (continua recebendo trechos), 'ended' (tem a marca de fim), 'master' (aponta para outra lista) ou null.
     *
     * @return array{0: ?string, 1: ?string} situação e, na lista mestre, o endereço da primeira variante
     */
    public static function playlist(string $body): array
    {
        if (! str_starts_with(ltrim($body, "\xEF\xBB\xBF \r\n"), '#EXTM3U')) {
            return [null, null];
        }
        $lines = preg_split('/\R/', $body) ?: [];
        foreach ($lines as $i => $l) {
            if (str_starts_with($l, '#EXT-X-STREAM-INF')) {
                foreach (array_slice($lines, $i + 1) as $u) {
                    if (($u = trim($u)) !== '' && $u[0] !== '#') {
                        return ['master', $u];
                    }
                }
            }
        }
        if (str_contains($body, '#EXT-X-ENDLIST') || str_contains($body, '#EXT-X-PLAYLIST-TYPE:VOD')) {
            return ['ended', null];
        }

        return [str_contains($body, '#EXTINF') ? 'live' : null, null];
    }

    /** Endereço da variante a partir do endereço da lista mestre. */
    public static function resolve(string $base, string $ref): string
    {
        if (preg_match('#^https?://#i', $ref)) {
            return $ref;
        }
        $p = parse_url($base);
        $root = "https://{$p['host']}";
        if (str_starts_with($ref, '//')) {
            return "https:{$ref}";
        }

        return str_starts_with($ref, '/') ? $root.$ref : $root.substr($p['path'] ?? '/', 0, (int) strrpos($p['path'] ?? '/', '/') + 1).$ref;
    }

    /** "1:02:03", "45:10" ou "90" (segundos) → segundos. */
    public static function duration(?string $v): ?int
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^(?:(?:(\d{1,2}):)?([0-5]?\d):)?(\d{1,5})$/', $v, $m) || (str_contains($v, ':') && (int) $m[3] > 59)) {
            throw new TvError('invalid_duration', 'Escreva a duração como 12:30 ou 1:05:00.');
        }

        return (int) ($m[1] ?: 0) * 3600 + (int) ($m[2] ?: 0) * 60 + (int) $m[3];
    }
}
