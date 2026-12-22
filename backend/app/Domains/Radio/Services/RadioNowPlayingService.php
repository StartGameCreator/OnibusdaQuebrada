<?php

namespace App\Domains\Radio\Services;

use App\Domains\Radio\Models\RadioProgram;
use App\Domains\Radio\Models\RadioStation;
use App\Domains\Schedule\Services\ScheduleQuery;
use App\Integrations\AzuraCast\AzuraCastClient;
use App\Integrations\AzuraCast\AzuraCastException;
use Carbon\CarbonImmutable;

/**
 * Dados públicos do player (site radio.daquebrada.app.br e aba Rádio do app de ônibus).
 * Fonte principal: AzuraCast. Sem AzuraCast (ou fora do ar), usa a URL de streaming e a
 * grade cadastradas no painel — nunca inventa a música tocando.
 */
class RadioNowPlayingService
{
    /** Estação escolhida pelo ouvinte (endereço curto) ou a padrão. */
    public function station(?string $slug = null): ?RadioStation
    {
        return RadioStation::resolvePublic($slug);
    }

    /** Lista pública das rádios ativas (escolha da rádio da cidade). */
    public function stations(): array
    {
        return RadioStation::query()->where('is_active', true)->with('municipality:id,name,uf')
            ->orderByDesc('is_default')->orderBy('sort')->orderBy('name')->get()
            ->map(fn (RadioStation $s) => [
                'slug' => $s->slug, 'name' => $s->name, 'description' => $s->description, 'logo_url' => $s->logo_url,
                'city' => $s->municipality?->name, 'uf' => $s->municipality?->uf, 'municipality_id' => $s->municipality_id,
                'is_default' => $s->is_default,
            ])->values()->all();
    }

    public function now(RadioStation $station): array
    {
        $station->loadMissing('municipality:id,name,uf');
        $base = [
            'slug' => $station->slug,
            'city' => $station->municipality?->name,
            'uf' => $station->municipality?->uf,
            'name' => $station->name,
            'description' => $station->description,
            'logo_url' => $station->logo_url,
            'stream_url' => $station->stream_url,
            'site_url' => $station->public_site_url,
            'source' => 'manual',
            'is_online' => null,             // desconhecido sem AzuraCast
            'live' => ['is_live' => false, 'streamer_name' => null],
            'now_playing' => null,
            'playing_next' => null,
            'history' => [],
            'listeners' => null,
            'requests_enabled' => false,
            'current_program' => $this->currentProgram($station),
            'video' => $station->studioVideo(),
        ];

        if (! $station->hasAzuraCast()) {
            return $base;
        }

        try {
            $np = AzuraCastClient::for($station)->nowPlaying();
        } catch (AzuraCastException) {
            return [...$base, 'source' => 'azuracast_unavailable'];
        }

        $st = $np['station'] ?? [];

        return [
            ...$base,
            'source' => 'azuracast',
            'stream_url' => $this->httpsOnly($st['listen_url'] ?? null) ?? $station->stream_url,
            'hls_url' => ! empty($st['hls_enabled']) ? $this->httpsOnly($st['hls_url'] ?? null) : null,
            'is_online' => (bool) ($np['is_online'] ?? false),
            'live' => [
                'is_live' => (bool) ($np['live']['is_live'] ?? false),
                'streamer_name' => $np['live']['streamer_name'] ?? null ?: null,
            ],
            'now_playing' => isset($np['now_playing']) ? [
                ...$this->song($np['now_playing']['song'] ?? []),
                'elapsed' => (int) ($np['now_playing']['elapsed'] ?? 0),
                'duration' => (int) ($np['now_playing']['duration'] ?? 0),
                'played_at' => (int) ($np['now_playing']['played_at'] ?? 0),
                'is_request' => (bool) ($np['now_playing']['is_request'] ?? false),
            ] : null,
            'playing_next' => isset($np['playing_next']['song']) ? $this->song($np['playing_next']['song']) : null,
            'history' => array_map(fn ($h) => [...$this->song($h['song'] ?? []), 'played_at' => (int) ($h['played_at'] ?? 0)],
                array_slice($np['song_history'] ?? [], 0, 8)),
            'listeners' => (int) ($np['listeners']['current'] ?? $np['listeners']['total'] ?? 0),
            'requests_enabled' => (bool) ($st['requests_enabled'] ?? false),
        ];
    }

    /** Grade: AzuraCast (playlists e locutores agendados) + grade editorial do painel. */
    public function schedule(RadioStation $station): array
    {
        $azura = [];
        if ($station->hasAzuraCast()) {
            try {
                $azura = array_map(fn ($e) => [
                    'type' => $e['type'] ?? null,
                    'name' => $e['name'] ?? $e['title'] ?? '',
                    'description' => $e['description'] ?? null,
                    'start' => $e['start'] ?? null,
                    'end' => $e['end'] ?? null,
                    'is_now' => (bool) ($e['is_now'] ?? false),
                ], AzuraCastClient::for($station)->schedule(30));
            } catch (AzuraCastException) {
                $azura = [];
            }
        }

        return [
            'upcoming' => $azura,
            'programs' => $station->programs->map->only(['id', 'name', 'host', 'weekday', 'starts_at', 'ends_at', 'description'])->values(),
            'current_program' => $this->currentProgram($station),
        ];
    }

    private function currentProgram(RadioStation $station): ?array
    {
        $now = CarbonImmutable::now(ScheduleQuery::TZ);
        $time = $now->format('H:i:s');

        return $station->programs->first(fn (RadioProgram $p) => $p->weekday === $now->dayOfWeek
            && $time >= $p->starts_at && $time < $p->ends_at)?->only(['id', 'name', 'host', 'starts_at', 'ends_at']);
    }

    private function song(array $s): array
    {
        return [
            'title' => (string) ($s['title'] ?? ''),
            'artist' => (string) ($s['artist'] ?? ''),
            'album' => $s['album'] ?? null ?: null,
            'art' => $this->httpsOnly($s['art'] ?? null),
            'text' => (string) ($s['text'] ?? trim(($s['artist'] ?? '').' - '.($s['title'] ?? ''), ' -')),
        ];
    }

    /** O site é HTTPS: links http quebrariam por conteúdo misto. */
    private function httpsOnly(?string $url): ?string
    {
        return $url && str_starts_with($url, 'https://') ? $url : null;
    }
}
