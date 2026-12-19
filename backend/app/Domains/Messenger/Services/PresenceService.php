<?php

namespace App\Domains\Messenger\Services;

use App\Domains\Messenger\Models\MessengerProfile;
use App\Domains\Radio\Services\RadioNowPlayingService;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Presença no Messenger, no estilo do antigo MSN: online, de qual app/site a pessoa está e
 * "♫ Ouvindo" quando a Rádio da Quebrada toca para ela. Tudo opcional (desligado por
 * padrão), visível só para conexões. Não usa os dados anônimos de audiência da rádio:
 * o aviso de "ouvindo" vem do próprio app da pessoa logada, só se ela ligou a opção.
 */
class PresenceService
{
    public const APPS = [
        'onibus_app' => 'no app Ônibus da Quebrada',
        'radio_site' => 'no site da Rádio da Quebrada',
        'news_site' => 'no Notícias da Quebrada',
        'imoveis_site' => 'no Imóveis da Quebrada',
        'gambiras_site' => 'no Gambiras da Quebrada',
        'carangos_site' => 'no Carangos da Quebrada',
        'cultura_site' => 'na Cultura da Quebrada',
        'profissionais_site' => 'no Profissionais da Quebrada',
        'cursos_site' => 'nos Cursos da Quebrada',
        'eventos_site' => 'no Eventos da Quebrada',
        'politica_site' => 'no Política da Quebrada',
        'motorista_site' => 'no Motorista da Quebrada',
        'marceneiro_site' => 'no Marceneiros da Quebrada',
        'admin' => 'no painel da Daquebrada',
    ];

    public function __construct(private readonly RadioNowPlayingService $np) {}

    public function beat(int $userId, string $app, bool $listening): void
    {
        $prev = Cache::get("msgr:presence:$userId");
        Cache::put("msgr:presence:$userId", [
            'app' => $app,
            'at' => now()->getTimestamp(),
            'listening' => $listening,
            'listening_since' => $listening ? ($prev['listening_since'] ?? now()->getTimestamp()) : null,
        ], (int) config('onibus.messenger.presence_ttl_seconds'));
    }

    public function offline(int $userId): void
    {
        Cache::forget("msgr:presence:$userId");
    }

    /** O que $viewer pode ver da presença de $profile (já sabendo que são conexões). */
    public function visibleFor(MessengerProfile $profile): array
    {
        $p = Cache::get("msgr:presence:{$profile->user_id}");
        $online = $p && (now()->getTimestamp() - $p['at']) <= (int) config('onibus.messenger.presence_ttl_seconds');
        $out = ['online' => null, 'where' => null, 'listening' => null, 'status_text' => $profile->status_text];
        if ($profile->show_online) {
            $out['online'] = (bool) $online;
        }
        if ($online && $profile->show_app) {
            $out['where'] = self::APPS[$p['app']] ?? null;
        }
        if ($online && $profile->show_listening && ($p['listening'] ?? false)) {
            $out['listening'] = $this->nowPlaying();
        }

        return $out;
    }

    /** Música no ar agora (cache curto; não consulta o AzuraCast por contato). */
    public function nowPlaying(): ?array
    {
        return Cache::remember('msgr:nowplaying', 30, function () {
            try {
                $station = $this->np->station();
                $now = $station ? $this->np->now($station) : null;
            } catch (Throwable) {
                $now = null;
            }
            if (! $now) {
                return ['station' => 'Rádio da Quebrada', 'artist' => null, 'title' => null, 'program' => null, 'is_live' => false];
            }

            return [
                'station' => $now['name'] ?? 'Rádio da Quebrada',
                'artist' => $now['now_playing']['artist'] ?? null,
                'title' => $now['now_playing']['title'] ?? null,
                'program' => $now['current_program']['name'] ?? null,
                'is_live' => (bool) ($now['live']['is_live'] ?? false),
                'streamer' => $now['live']['streamer_name'] ?? null,
            ];
        });
    }
}
