<?php

namespace App\Domains\Pros\Services;

use App\Domains\Pros\Models\ProProfile;
use App\Domains\Pros\Support\ProGeo;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Modo "Estou disponível": só existe com localização. Ligar exige a posição do aparelho; enquanto ligado,
 * o site manda a posição de tempos em tempos; sem posição nova por alguns minutos, o profissional fica
 * indisponível sozinho. Ao desligar, a posição ao vivo é apagada (fica só o registro de início e fim).
 */
class ProAvailabilityService
{
    private function point(array $d): array
    {
        $lat = (float) $d['lat'];
        $lng = (float) $d['lng'];
        if (! ProGeo::inBrazil($lat, $lng)) {
            throw new TrackingException('gps_outside', 'A posição do aparelho está fora do Brasil.', 422);
        }

        return [ProGeo::round($lat), ProGeo::round($lng), isset($d['accuracy']) ? min(32767, (int) $d['accuracy']) : null];
    }

    public function start(ProProfile $p, array $d): ProProfile
    {
        if ($p->status !== 'active') {
            throw new TrackingException('profile_inactive', 'Ative o perfil para ficar disponível.', 422);
        }
        [$lat, $lng, $acc] = $this->point($d);
        DB::transaction(function () use ($p, $lat, $lng, $acc) {
            if (! $p->is_available) {
                DB::table('pro_availability_sessions')->insert(['pro_profile_id' => $p->id, 'started_at' => now(), 'created_at' => now(), 'updated_at' => now()]);
            }
            $p->update(['is_available' => true, 'available_since' => $p->is_available ? $p->available_since : now(), 'live_lat' => $lat, 'live_lng' => $lng, 'live_accuracy_m' => $acc, 'live_at' => now(), 'last_active_at' => now()]);
        });

        return $p;
    }

    public function ping(ProProfile $p, array $d): ProProfile
    {
        if (! $p->is_available) {
            throw new TrackingException('not_available', 'Você está indisponível. Toque em "Estou disponível" para voltar.', 409);
        }
        [$lat, $lng, $acc] = $this->point($d);
        $p->update(['live_lat' => $lat, 'live_lng' => $lng, 'live_accuracy_m' => $acc, 'live_at' => now(), 'last_active_at' => now()]);
        DB::table('pro_availability_sessions')->where('pro_profile_id', $p->id)->whereNull('ended_at')->increment('pings');

        return $p;
    }

    public function stop(ProProfile $p, string $reason = 'manual'): void
    {
        DB::transaction(function () use ($p, $reason) {
            $this->closeBusy($p);
            DB::table('pro_availability_sessions')->where('pro_profile_id', $p->id)->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => $reason, 'updated_at' => now()]);
            $p->update(['is_available' => false, 'available_since' => null, 'live_lat' => null, 'live_lng' => null, 'live_accuracy_m' => null, 'live_at' => null, 'busy_since' => null, 'busy_order_id' => null]);
        });
    }

    /** Sem posição nova há X minutos (site fechado, sem sinal) ou disponível há mais de X horas: fica indisponível. */
    public function expire(): int
    {
        $n = 0;
        $stale = now()->subMinutes((int) config('onibus.pros.available_stale_minutes'));
        $max = now()->subHours((int) config('onibus.pros.available_max_hours'));
        ProProfile::where('is_available', true)->where(fn ($q) => $q->whereNull('live_at')->orWhere('live_at', '<', $stale)->orWhere('available_since', '<', $max))
            ->limit(1000)->get()->each(function ($p) use (&$n, $max) {
                $this->stop($p, $p->available_since && $p->available_since->lt($max) ? 'max_time' : 'no_signal');
                $n++;
            });

        return $n;
    }

    /**
     * "Em atendimento": continua online (localização segue ligada), mas aparece ocupado (amarelo) e sai
     * do topo das listas. Só para quem está disponível. Pode apontar um serviço aceito dele.
     */
    public function busy(ProProfile $p, bool $on, ?int $orderId = null): ProProfile
    {
        if ($on) {
            if (! $p->availableNow()) {
                throw new TrackingException('not_available', 'Fique disponível primeiro: “Em atendimento” é para quem está online.', 409);
            }
            if ($orderId && ! $p->orders()->whereKey($orderId)->where('status', 'accepted')->exists()) {
                throw new TrackingException('invalid_order', 'Esse serviço não está aceito no seu painel.', 422);
            }
            $p->update(['busy_since' => $p->busy_since ?? now(), 'busy_order_id' => $orderId]);
        } else {
            $this->closeBusy($p);
            $p->update(['busy_since' => null, 'busy_order_id' => null]);
        }

        return $p->refresh();
    }

    private function closeBusy(ProProfile $p): void
    {
        if ($p->busy_since) {
            DB::table('pro_availability_sessions')->where('pro_profile_id', $p->id)->whereNull('ended_at')
                ->increment('busy_minutes', (int) $p->busy_since->diffInMinutes(now(), true));
        }
    }

    public function status(ProProfile $p): array
    {
        return ['available' => (bool) $p->is_available, 'busy' => (bool) $p->busy_since, 'busy_since' => $p->busy_since?->toIso8601String(), 'busy_order_id' => $p->busy_order_id, 'since' => $p->available_since?->toIso8601String(), 'last_ping_at' => $p->live_at?->toIso8601String(),
            'accuracy_m' => $p->live_accuracy_m, 'ping_seconds' => (int) config('onibus.pros.available_ping_seconds'),
            'stale_minutes' => (int) config('onibus.pros.available_stale_minutes'), 'max_hours' => (int) config('onibus.pros.available_max_hours')];
    }
}
