<?php

namespace App\Domains\Learning\Services;

use App\Domains\News\Services\VideoEmbed;

/**
 * Vídeo de aula hospedado fora (ADR-055). O conteúdo escrito da aula fica no projeto; o vídeo fica na
 * plataforma de quem gravou. Lista fechada de plataformas e domínios; aceita o link ou o código
 * <iframe> colado, mas guarda só provedor + referência. O endereço do iframe é sempre montado aqui.
 *
 * YouTube (vídeo, Shorts, live, playlist), Facebook (vídeo, reel), Instagram (post, reel, IGTV),
 * TikTok (vídeo), Vimeo, Dailymotion e Google Drive (arquivo de vídeo compartilhado).
 */
final class CourseVideo
{
    /** [nome, formato]: formato vertical para vídeos de celular (Shorts, Reels, TikTok). */
    public const PROVIDERS = [
        'youtube' => ['YouTube', 'landscape'], 'youtube_short' => ['YouTube Shorts', 'vertical'], 'youtube_playlist' => ['Playlist do YouTube', 'landscape'],
        'facebook' => ['Facebook', 'landscape'], 'instagram' => ['Instagram', 'vertical'], 'tiktok' => ['TikTok', 'vertical'],
        'vimeo' => ['Vimeo', 'landscape'], 'dailymotion' => ['Dailymotion', 'landscape'], 'gdrive' => ['Google Drive', 'landscape'],
    ];

    /** Domínios que o site pode incorporar (CSP frame-src do nginx de cursos.). */
    public const FRAME_HOSTS = ['https://www.youtube-nocookie.com', 'https://www.facebook.com', 'https://www.instagram.com', 'https://www.tiktok.com', 'https://player.vimeo.com', 'https://www.dailymotion.com', 'https://drive.google.com'];

    /** @return array{provider: string, ref: string}|null */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);
        if (stripos($input, '<iframe') !== false || stripos($input, '<blockquote') !== false) {
            if (preg_match('/\ssrc=["\']([^"\']+)["\']/i', $input, $m)) {
                $input = html_entity_decode($m[1]);
            } elseif (preg_match('/\s(?:cite|data-instgrm-permalink)=["\']([^"\']+)["\']/i', $input, $m)) {
                $input = html_entity_decode($m[1]); // código de incorporar do TikTok/Instagram (blockquote)
            } else {
                return null;
            }
        }
        if (str_starts_with($input, '//')) {
            $input = 'https:'.$input;
        }
        if (! preg_match('#^https?://#i', $input) && preg_match('#^(www\.)?[a-z0-9.-]+\.[a-z]{2,}/#i', $input)) {
            $input = 'https://'.$input;
        }
        $p = parse_url($input);
        if (! $p || ! in_array(strtolower($p['scheme'] ?? ''), ['http', 'https'], true) || empty($p['host'])) {
            return null;
        }
        $host = strtolower(preg_replace('/^(www\.|m\.|mobile\.|web\.|music\.|br\.)/', '', $p['host']) ?? '');
        $path = $p['path'] ?? '/';
        parse_str($p['query'] ?? '', $q);

        // YouTube: Shorts (vertical) e playlist; o resto pelo leitor do portal de notícias
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            if (preg_match('#^/shorts/([A-Za-z0-9_-]{11})(?:[/?]|$)#', $path, $m)) {
                return ['provider' => 'youtube_short', 'ref' => $m[1]];
            }
            if (! empty($q['list']) && preg_match('/^[A-Za-z0-9_-]{10,64}$/', (string) $q['list']) && in_array($path, ['/playlist', '/embed/videoseries'], true)) {
                return ['provider' => 'youtube_playlist', 'ref' => (string) $q['list']];
            }
        }
        // Instagram: /p/{código}, /reel/{código}, /reels/{código}, /tv/{código} (também com /usuario/ antes)
        if ($host === 'instagram.com' && preg_match('#^/(?:[A-Za-z0-9._]+/)?(p|reels?|tv)/([A-Za-z0-9_-]{5,40})/?(?:embed/?(?:captioned/?)?)?$#', $path, $m)) {
            return ['provider' => 'instagram', 'ref' => ($m[1] === 'p' ? 'p' : ($m[1] === 'tv' ? 'tv' : 'reel')).'/'.$m[2]];
        }
        // TikTok: /@usuario/video/{id} e o player /embed/v2/{id} ou /player/v1/{id}
        if ($host === 'tiktok.com') {
            if (preg_match('#^/@[A-Za-z0-9._-]+/video/(\d{8,25})/?$#', $path, $m) || preg_match('#^/(?:embed(?:/v2)?|player/v1)/(\d{8,25})/?$#', $path, $m)) {
                return ['provider' => 'tiktok', 'ref' => $m[1]];
            }

            return null; // vm.tiktok.com / vt.tiktok.com (link curto) não dá para resolver sem visitar o link
        }
        // Vimeo: vimeo.com/{id}, vimeo.com/{id}/{hash} (não listado), player.vimeo.com/video/{id}?h={hash}
        if ($host === 'vimeo.com' && preg_match('#^/(?:channels/[A-Za-z0-9_-]+/|groups/[A-Za-z0-9_-]+/videos/)?(\d{5,12})(?:/([0-9a-f]{6,20}))?/?$#', $path, $m)) {
            return ['provider' => 'vimeo', 'ref' => $m[1].(! empty($m[2]) ? ':'.$m[2] : '')];
        }
        if ($host === 'player.vimeo.com' && preg_match('#^/video/(\d{5,12})/?$#', $path, $m)) {
            $h = isset($q['h']) && preg_match('/^[0-9a-f]{6,20}$/', (string) $q['h']) ? ':'.$q['h'] : '';

            return ['provider' => 'vimeo', 'ref' => $m[1].$h];
        }
        // Dailymotion: /video/{id}, dai.ly/{id}, /embed/video/{id}, geo.dailymotion.com/player.html?video={id}
        if ($host === 'dailymotion.com' && preg_match('#^/(?:embed/)?video/([A-Za-z0-9]{5,12})#', $path, $m)) {
            return ['provider' => 'dailymotion', 'ref' => $m[1]];
        }
        if ($host === 'dai.ly' && preg_match('#^/([A-Za-z0-9]{5,12})/?$#', $path, $m)) {
            return ['provider' => 'dailymotion', 'ref' => $m[1]];
        }
        if ($host === 'geo.dailymotion.com' && isset($q['video']) && preg_match('/^[A-Za-z0-9]{5,12}$/', (string) $q['video'])) {
            return ['provider' => 'dailymotion', 'ref' => (string) $q['video']];
        }
        // Google Drive: /file/d/{id}/view|preview (o arquivo precisa estar compartilhado como "qualquer pessoa com o link")
        if ($host === 'drive.google.com' && preg_match('#^/file/d/([A-Za-z0-9_-]{20,80})(?:/(?:view|preview|edit))?/?$#', $path, $m)) {
            return ['provider' => 'gdrive', 'ref' => $m[1]];
        }

        return VideoEmbed::parse($input);
    }

    public static function toArray(string $provider, string $ref): array
    {
        [$label, $aspect] = self::PROVIDERS[$provider] ?? [$provider, 'landscape'];
        $e = rawurlencode(...);
        [$embed, $watch, $thumb] = match ($provider) {
            'youtube_short' => ["https://www.youtube-nocookie.com/embed/{$e($ref)}?rel=0&modestbranding=1&playsinline=1", "https://www.youtube.com/shorts/{$e($ref)}", "https://i.ytimg.com/vi/{$e($ref)}/hqdefault.jpg"],
            'youtube_playlist' => ["https://www.youtube-nocookie.com/embed/videoseries?list={$e($ref)}&rel=0&modestbranding=1&playsinline=1", "https://www.youtube.com/playlist?list={$e($ref)}", null],
            'instagram' => ['https://www.instagram.com/'.self::igPath($ref).'/embed/', 'https://www.instagram.com/'.self::igPath($ref).'/', null],
            'tiktok' => ["https://www.tiktok.com/embed/v2/{$e($ref)}", "https://www.tiktok.com/embed/v2/{$e($ref)}", null],
            'vimeo' => self::vimeo($ref),
            'dailymotion' => ["https://www.dailymotion.com/embed/video/{$e($ref)}", "https://www.dailymotion.com/video/{$e($ref)}", "https://www.dailymotion.com/thumbnail/video/{$e($ref)}"],
            'gdrive' => ["https://drive.google.com/file/d/{$e($ref)}/preview", "https://drive.google.com/file/d/{$e($ref)}/view", null],
            default => [VideoEmbed::embedUrl($provider, $ref), VideoEmbed::watchUrl($provider, $ref), VideoEmbed::thumbnailUrl($provider, $ref)],
        };

        return ['provider' => $provider, 'label' => $label, 'aspect' => $aspect, 'embed_url' => $embed, 'watch_url' => $watch, 'thumbnail_url' => $thumb];
    }

    private static function igPath(string $ref): string
    {
        [$kind, $code] = array_pad(explode('/', $ref, 2), 2, '');

        return (in_array($kind, ['p', 'reel', 'tv'], true) ? $kind : 'p').'/'.rawurlencode($code);
    }

    /** @return array{0: string, 1: string, 2: null} */
    private static function vimeo(string $ref): array
    {
        [$id, $hash] = array_pad(explode(':', $ref, 2), 2, null);
        $id = rawurlencode($id);

        return [
            "https://player.vimeo.com/video/{$id}?dnt=1".($hash ? '&h='.rawurlencode($hash) : ''),
            "https://vimeo.com/{$id}".($hash ? '/'.rawurlencode($hash) : ''),
            null,
        ];
    }

    /**
     * Vídeos citados dentro do texto da aula: cada parágrafo que é só um link de vídeo reconhecido vira
     * player. Devolve [link exatamente como escrito => bloco do vídeo] (máx. 20 por aula).
     */
    public static function embedsIn(?string $content): array
    {
        $out = [];
        foreach (preg_split('/\n{2,}/', str_replace("\r\n", "\n", (string) $content)) ?: [] as $block) {
            $line = trim($block);
            if ($line === '' || str_contains($line, ' ') || str_contains($line, "\n") || ! preg_match('#^https://#i', $line) || isset($out[$line])) {
                continue;
            }
            if ($v = self::parse($line)) {
                $out[$line] = self::toArray($v['provider'], $v['ref']);
            }
            if (count($out) >= 20) {
                break;
            }
        }

        return $out;
    }
}
