<?php

namespace App\Domains\Radio\Support;

use App\Domains\Learning\Services\CourseVideo;

/**
 * Câmera do estúdio da rádio (janela de vídeo do locutor no site radio.daquebrada.app.br).
 *
 * Aceita três tipos de fonte, sempre guardando só provedor + referência (nunca HTML colado):
 * - Live do canal do YouTube (youtube.com/channel/UC…/live): mostra sempre a transmissão atual do canal;
 * - Vídeo/live das plataformas da lista fechada do `CourseVideo` (YouTube, Vimeo, Facebook…);
 * - Transmissão própria em HTTPS (.m3u8 HLS, .mp4 ou .webm), tocada pela tag <video> do navegador;
 * - Live do TikTok (tiktok.com/@perfil/live): o TikTok não deixa embutir a live em outro site, então a janela
 *   mostra um cartão com o botão que abre a live no TikTok (nada de iframe nem de API não oficial).
 *
 * O site mostra o vídeo sem som: o áudio do locutor já sai pelo player da rádio.
 */
final class StudioVideo
{
    /** @return array{provider: string, ref: string}|null */
    public static function parse(?string $input): ?array
    {
        $input = trim((string) $input);
        if ($input === '') {
            return null;
        }
        $p = parse_url($input);
        $host = strtolower(preg_replace('/^(www\.|m\.)/', '', (string) ($p['host'] ?? '')) ?? '');
        $path = (string) ($p['path'] ?? '/');

        // Live do canal: youtube.com/channel/UC…(/live)
        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)
            && preg_match('#^/channel/(UC[A-Za-z0-9_-]{22})(?:/live|/streams)?/?$#', $path, $m)) {
            return ['provider' => 'youtube_channel', 'ref' => $m[1]];
        }
        if (($p['host'] ?? '') === 'www.youtube-nocookie.com' || $host === 'youtube.com') {
            parse_str((string) ($p['query'] ?? ''), $q);
            if ($path === '/embed/live_stream' && isset($q['channel']) && preg_match('/^UC[A-Za-z0-9_-]{22}$/', (string) $q['channel'])) {
                return ['provider' => 'youtube_channel', 'ref' => (string) $q['channel']];
            }
        }

        // Live do TikTok: tiktok.com/@perfil/live (perfil com 2 a 24 caracteres: letras, números, _ e .)
        if ($host === 'tiktok.com' && preg_match('#^/@([A-Za-z0-9_.]{2,24})/live/?$#', $path, $m)) {
            return ['provider' => 'tiktok_live', 'ref' => $m[1]];
        }

        // Transmissão própria (HTTPS obrigatório: o site é HTTPS)
        if (strtolower((string) ($p['scheme'] ?? '')) === 'https' && $host !== '' && ! isset($p['user']) && ! isset($p['pass'])
            && preg_match('/\.(m3u8|mp4|webm)$/i', $path) && strlen($input) <= 500 && ! preg_match('/[\s<>"\']/', $input)) {
            return ['provider' => 'stream', 'ref' => $input];
        }

        return CourseVideo::parse($input);
    }

    /** Dados públicos da janela de vídeo. */
    public static function toArray(string $provider, string $ref): array
    {
        if ($provider === 'youtube_channel') {
            $c = rawurlencode($ref);

            return [
                'provider' => 'youtube_channel', 'label' => 'YouTube (ao vivo do canal)', 'kind' => 'embed',
                'embed_url' => "https://www.youtube-nocookie.com/embed/live_stream?channel={$c}&autoplay=1&mute=1&playsinline=1&rel=0&modestbranding=1",
                'watch_url' => "https://www.youtube.com/channel/{$c}/live", 'thumbnail_url' => null,
            ];
        }
        if ($provider === 'tiktok_live') {
            return [
                'provider' => 'tiktok_live', 'label' => 'Ao vivo no TikTok (@'.$ref.')', 'kind' => 'link',
                'embed_url' => null, 'watch_url' => 'https://www.tiktok.com/@'.rawurlencode($ref).'/live', 'thumbnail_url' => null,
            ];
        }
        if ($provider === 'stream') {
            return [
                'provider' => 'stream', 'label' => 'Transmissão própria', 'kind' => str_ends_with(strtolower((string) parse_url($ref, PHP_URL_PATH)), '.m3u8') ? 'hls' : 'file',
                'embed_url' => null, 'watch_url' => null, 'thumbnail_url' => null, 'src' => $ref,
            ];
        }

        $v = CourseVideo::toArray($provider, $ref);
        if (str_starts_with((string) $v['embed_url'], 'https://www.youtube-nocookie.com/')) {
            // Toca sozinho e sem som depois do toque em "Ver o estúdio" (o som vem do player da rádio)
            $v['embed_url'] .= (str_contains($v['embed_url'], '?') ? '&' : '?').'autoplay=1&mute=1';
        }

        return [...$v, 'kind' => 'embed'];
    }

    /** O que o painel mostra no campo para editar (link reconstruído, nunca o HTML original). */
    public static function inputFor(string $provider, string $ref): string
    {
        return match ($provider) {
            'youtube_channel' => 'https://www.youtube.com/channel/'.$ref.'/live',
            'tiktok_live' => 'https://www.tiktok.com/@'.$ref.'/live',
            'stream' => $ref,
            default => (string) (CourseVideo::toArray($provider, $ref)['watch_url'] ?? ''),
        };
    }
}
