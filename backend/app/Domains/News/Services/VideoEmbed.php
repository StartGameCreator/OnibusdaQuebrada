<?php

namespace App\Domains\News\Services;

/**
 * Converte um link (ou o código <iframe> colado) do YouTube ou do Facebook em
 * provedor + referência. O endereço de incorporação é sempre montado aqui, a partir
 * de uma lista fechada de domínios: o HTML colado pela redação nunca vai para o site.
 */
final class VideoEmbed
{
    /** @return array{provider: 'youtube'|'facebook', ref: string}|null */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        // Código <iframe ... src="..."> colado do YouTube ou do Facebook
        if (stripos($input, '<iframe') !== false) {
            if (! preg_match('/\ssrc=["\']([^"\']+)["\']/i', $input, $m)) {
                return null;
            }
            $input = html_entity_decode($m[1]);
        }
        if (str_starts_with($input, '//')) {
            $input = 'https:'.$input;
        }
        $parts = parse_url($input);
        if (! $parts || ! in_array($parts['scheme'] ?? '', ['http', 'https'], true) || empty($parts['host'])) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.)/', '', $parts['host']));
        $path = $parts['path'] ?? '/';
        parse_str($parts['query'] ?? '', $q);
        $id = '[A-Za-z0-9_-]{11}';

        // YouTube: watch?v=, youtu.be/, shorts/, live/, embed/ (também youtube-nocookie)
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com', 'music.youtube.com'], true)) {
            if ($path === '/watch' && isset($q['v']) && preg_match("/^$id$/", (string) $q['v'])) {
                return ['provider' => 'youtube', 'ref' => $q['v']];
            }
            if (preg_match("#^/(?:shorts|live|embed|v)/($id)(?:[/?]|$)#", $path, $m)) {
                return ['provider' => 'youtube', 'ref' => $m[1]];
            }

            return null;
        }
        if ($host === 'youtu.be' && preg_match("#^/($id)$#", $path, $m)) {
            return ['provider' => 'youtube', 'ref' => $m[1]];
        }

        // Facebook: plugin de vídeo (iframe), /{pagina}/videos/{id}, /watch/?v=, /reel/{id}, /share/v/{codigo}
        if ($host === 'facebook.com') {
            if ($path === '/plugins/video.php' && ! empty($q['href'])) {
                return self::parse((string) $q['href']);
            }
            if (preg_match('#^/watch/?$#', $path) && isset($q['v']) && ctype_digit((string) $q['v'])) {
                return ['provider' => 'facebook', 'ref' => 'https://www.facebook.com/watch/?v='.$q['v']];
            }
            if (preg_match('#^/([A-Za-z0-9.\-]+)/videos/(?:[^/]+/)?(\d+)/?$#', $path, $m)) {
                return ['provider' => 'facebook', 'ref' => 'https://www.facebook.com/'.$m[1].'/videos/'.$m[2].'/'];
            }
            if (preg_match('#^/reel/(\d+)/?$#', $path, $m)) {
                return ['provider' => 'facebook', 'ref' => 'https://www.facebook.com/reel/'.$m[1]];
            }
            if (preg_match('#^/share/v/([A-Za-z0-9]+)/?$#', $path, $m)) {
                return ['provider' => 'facebook', 'ref' => 'https://www.facebook.com/share/v/'.$m[1].'/'];
            }
        }

        return null;
    }

    public static function embedUrl(string $provider, string $ref): string
    {
        return $provider === 'youtube'
            // youtube-nocookie: não grava cookies de rastreamento antes de o leitor dar o play
            ? 'https://www.youtube-nocookie.com/embed/'.rawurlencode($ref).'?rel=0&modestbranding=1&playsinline=1'
            : 'https://www.facebook.com/plugins/video.php?href='.rawurlencode($ref).'&show_text=false';
    }

    public static function thumbnailUrl(string $provider, string $ref): ?string
    {
        // O Facebook não oferece miniatura pública sem login de API: a redação envia a capa.
        return $provider === 'youtube' ? 'https://i.ytimg.com/vi/'.rawurlencode($ref).'/hqdefault.jpg' : null;
    }

    public static function watchUrl(string $provider, string $ref): string
    {
        return $provider === 'youtube' ? 'https://www.youtube.com/watch?v='.rawurlencode($ref) : $ref;
    }

    /** Bloco público usado pela API. */
    public static function toArray(string $provider, string $ref, bool $live = false): array
    {
        return [
            'provider' => $provider,
            'embed_url' => self::embedUrl($provider, $ref),
            'thumbnail_url' => self::thumbnailUrl($provider, $ref),
            'watch_url' => self::watchUrl($provider, $ref),
            'is_live' => $live,
        ];
    }
}
