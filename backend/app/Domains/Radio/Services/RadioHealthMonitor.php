<?php

namespace App\Domains\Radio\Services;

use App\Domains\Radio\Models\RadioHealthEvent;
use App\Domains\Radio\Models\RadioStation;
use App\Integrations\AzuraCast\AzuraCastClient;
use App\Integrations\AzuraCast\AzuraCastException;
use Illuminate\Support\Facades\Log;

/**
 * Vigia a rádio a cada minuto. Se a estação ficar fora do ar por mais que o limite
 * configurado, pede ao AzuraCast para reiniciar os serviços da estação (no máximo uma
 * vez a cada intervalo de espera). A saúde dos containers em si fica com o Docker
 * (restart: unless-stopped) e o script infrastructure/azuracast/healthcheck.sh.
 */
class RadioHealthMonitor
{
    /** Verifica todas as rádios ativas com AzuraCast; devolve a situação da padrão (compatível com o comando). */
    public function run(): ?string
    {
        $out = null;
        $stations = RadioStation::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('id')->get();
        foreach ($stations as $i => $station) {
            if ($station->hasAzuraCast()) {
                $status = $this->check($station);
                $out ??= $i === 0 ? $status : null;
            }
        }

        return $out;
    }

    public function check(RadioStation $station): string
    {
        $client = AzuraCastClient::for($station);
        try {
            $online = (bool) ($client->nowPlaying(fresh: true)['is_online'] ?? false);
            $status = $online ? 'online' : 'offline';
        } catch (AzuraCastException $e) {
            $status = 'unreachable';
        }

        $previous = $station->health_status;
        $station->forceFill([
            'health_status' => $status,
            'health_checked_at' => now(),
            'offline_since' => $status === 'online' ? null : ($station->offline_since ?? now()),
        ])->save();

        if ($status !== $previous) {
            $this->event($station, $status, $previous ? "Antes: {$previous}" : null);
            if ($status !== 'online') {
                Log::critical('Rádio fora do ar', ['status' => $status, 'station' => $station->slug]);
            }
        }

        $after = (int) config('onibus.radio.recover_after_minutes', 2);
        $cooldown = (int) config('onibus.radio.recover_cooldown_minutes', 10);
        if ($status === 'offline' && $station->auto_recover && $station->canManageAzuraCast()
            && $station->offline_since->lte(now()->subMinutes($after))
            && (! $station->last_recovery_at || $station->last_recovery_at->lte(now()->subMinutes($cooldown)))) {
            $station->forceFill(['last_recovery_at' => now()])->save();
            try {
                $client->restart();
                $this->event($station, 'recovery_requested', 'Reinício automático da estação solicitado ao AzuraCast.');
            } catch (AzuraCastException $e) {
                $this->event($station, 'recovery_failed', $e->getMessage());
            }
        }

        return $status;
    }

    public function event(RadioStation $station, string $event, ?string $detail = null, ?int $userId = null): void
    {
        RadioHealthEvent::create(['radio_station_id' => $station->id, 'event' => $event, 'detail' => $detail ? mb_substr($detail, 0, 500) : null, 'user_id' => $userId]);
    }
}
