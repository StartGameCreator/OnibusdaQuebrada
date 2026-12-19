<?php

namespace App\Domains\Trip\Services;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Transit\Models\StopWait;
use App\Domains\Trip\Models\OnboardCheckin;

/**
 * "Estou neste ônibus": quantos usuários do app estão a bordo de cada viagem.
 * A posição do passageiro é usada uma única vez, para conferir que ele está junto do ônibus,
 * e não é armazenada.
 */
final class OnboardService
{
    public function __construct(private readonly LivePositionStore $live) {}

    public function checkIn(int $vehicleId, string $deviceId, float $lat, float $lng, ?float $accuracyM): OnboardCheckin
    {
        $session = OperationalSession::active()->where('vehicle_id', $vehicleId)->first()
            ?? throw new TrackingException('vehicle_not_operating', 'Este ônibus não está em operação agora.', 409);

        $p = $this->live->get($vehicleId);
        if (! $p || $p->sessionId !== $session->public_id || $p->recordedAt->lt(now()->subSeconds(120))) {
            throw new TrackingException('position_unavailable', 'A posição deste ônibus está desatualizada. Tente em instantes.', 409);
        }

        $tolerance = (float) config('onibus.onboard.max_distance_m') + min(100.0, (float) ($accuracyM ?? 50));
        if (Geo::distanceMeters($lat, $lng, $p->lat, $p->lng) > $tolerance) {
            throw new TrackingException('too_far_from_vehicle', 'Você parece não estar dentro deste ônibus.');
        }

        $hash = $this->hash($deviceId);
        StopWait::where('device_hash', $hash)->delete(); // embarcou: deixa de contar no ponto

        return OnboardCheckin::updateOrCreate(['device_hash' => $hash], [
            'operational_session_id' => $session->id,
            'vehicle_id' => $vehicleId,
            'expires_at' => now()->addMinutes((int) config('onibus.onboard.ttl_min')),
        ]);
    }

    public function checkOut(string $deviceId): void
    {
        OnboardCheckin::where('device_hash', $this->hash($deviceId))->delete();
    }

    /**
     * @param  list<int>  $sessionIds
     * @return array<int, int> operational_session_id => quantidade
     */
    public function counts(array $sessionIds): array
    {
        if (! $sessionIds) {
            return [];
        }

        return OnboardCheckin::whereIn('operational_session_id', $sessionIds)
            ->where('expires_at', '>', now())
            ->selectRaw('operational_session_id, COUNT(*) as total')
            ->groupBy('operational_session_id')
            ->pluck('total', 'operational_session_id')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    /**
     * Contagem em faixa para números pequenos e proporção sobre a capacidade cadastrada.
     *
     * @return array{label: string, min: int, percent_of_capacity: ?int}
     */
    public static function present(int $count, ?int $capacity): array
    {
        $exactFrom = (int) config('onibus.stops.exact_count_from', 3);
        $label = match (true) {
            $count === 0 => '0',
            $count < $exactFrom => '1–'.($exactFrom - 1),
            default => (string) $count,
        };
        $min = $count === 0 ? 0 : ($count < $exactFrom ? 1 : $count);

        return [
            'label' => $label,
            'min' => $min,
            'percent_of_capacity' => $capacity ? (int) round(min(100, $min / $capacity * 100)) : null,
        ];
    }

    public function purgeExpired(): int
    {
        return OnboardCheckin::where('expires_at', '<=', now())->delete();
    }

    private function hash(string $deviceId): string
    {
        return hash_hmac('sha256', $deviceId, (string) config('app.key'));
    }
}
