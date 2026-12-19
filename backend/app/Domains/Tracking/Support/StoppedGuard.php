<?php

namespace App\Domains\Tracking\Support;

use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;

/**
 * Segurança viária: ações que exigem atenção (registrar ocorrência, escrever mensagem) só com o
 * veículo parado. Confere a velocidade informada pelo aparelho e a última posição recebida.
 */
final class StoppedGuard
{
    public function __construct(private readonly LivePositionStore $live) {}

    public function isMoving(?OperationalSession $session, ?float $clientSpeedKmh): bool
    {
        $limit = (float) config('onibus.occurrences.max_report_speed_kmh');

        if ($clientSpeedKmh !== null && $clientSpeedKmh > $limit) {
            return true;
        }
        if (! $session) {
            return false;
        }

        $p = $this->live->get($session->vehicle_id);

        return $p && $p->sessionId === $session->public_id
            && $p->recordedAt->gt(now()->subSeconds(30))
            && ($p->speedKmh ?? 0) > $limit;
    }

    public function assert(?OperationalSession $session, ?float $clientSpeedKmh, string $action = 'fazer isso'): void
    {
        if ($this->isMoving($session, $clientSpeedKmh)) {
            throw new TrackingException('vehicle_moving', "Por segurança, {$action} somente com o ônibus parado.");
        }
    }
}
