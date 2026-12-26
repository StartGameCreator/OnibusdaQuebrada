<?php

namespace App\Integrations\Tv;

use App\Domains\Tv\Engine\Source;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * HLS: lê a lista e vê se ela continua aberta. YouTube: Data API v3 (videos.list, campo snippet.liveBroadcastContent),
 * só com YOUTUBE_API_KEY. Só acessa domínios liberados pelo superadministrador, em https, sem seguir redirecionamento.
 */
class HttpStreamProbe implements StreamProbe
{
    public function supports(string $provider): bool
    {
        return $provider === 'hls' || ($provider === 'youtube' && (string) config('services.youtube.key') !== '');
    }

    public function check(string $provider, string $ref): string
    {
        if (! $this->supports($provider)) {
            return 'unchecked';
        }
        try {
            return $provider === 'youtube' ? $this->youtube($ref) : $this->hls($ref);
        } catch (Throwable $e) {
            Log::info('tv.probe_failed', ['provider' => $provider, 'error' => class_basename($e)]);

            // Falha do Google não derruba uma transmissão que pode estar no ar; lista HLS que não abre é falta de sinal
            return $provider === 'youtube' ? 'unchecked' : 'none';
        }
    }

    private function youtube(string $id): string
    {
        $r = Http::timeout(8)->withHeaders(['X-Goog-Api-Key' => (string) config('services.youtube.key')])->get('https://www.googleapis.com/youtube/v3/videos', ['part' => 'snippet,liveStreamingDetails', 'id' => $id]);
        if (! $r->ok()) {
            return 'unchecked';
        }
        $v = $r->json('items.0');
        if (! $v) {
            return 'none';
        }
        if (($v['snippet']['liveBroadcastContent'] ?? '') === 'live') {
            return 'ok';
        }

        return ! empty($v['liveStreamingDetails']['actualEndTime']) ? 'ended' : 'none';
    }

    private function hls(string $url): string
    {
        for ($hop = 0; $hop < 2; $hop++) {
            [$state, $next] = Source::playlist($this->fetch($url));
            if ($state !== 'master') {
                return match ($state) {
                    'live' => 'ok', 'ended' => 'ended', default => 'none'
                };
            }
            $url = Source::resolve($url, (string) $next);
        }

        return 'none';
    }

    private function fetch(string $url): string
    {
        $p = parse_url($url);
        $host = Source::host((string) ($p['host'] ?? ''));
        if (($p['scheme'] ?? '') !== 'https' || $host === null || isset($p['port']) || ! Source::allowed($host, TvSettings::get('media_hosts'))) {
            return '';
        }
        // Domínio liberado que aponta para a rede interna do servidor não é consultado
        foreach (gethostbynamel($host) ?: [] as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                return '';
            }
        }
        $r = Http::timeout(6)->withoutRedirecting()->withHeaders(['Range' => 'bytes=0-262143'])->get($url);

        return $r->successful() ? substr($r->body(), 0, 262144) : '';
    }
}
