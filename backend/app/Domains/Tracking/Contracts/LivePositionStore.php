<?php

namespace App\Domains\Tracking\Contracts;

use App\Domains\Tracking\Data\LivePosition;

/** Armazena a última posição conhecida de cada veículo em operação. */
interface LivePositionStore
{
    public function put(LivePosition $position): void;

    public function get(int $vehicleId): ?LivePosition;

    /** @return list<LivePosition> */
    public function all(?int $lineId = null): array;

    public function forget(int $vehicleId): void;

    /**
     * Remove posições com recorded_at anterior ao limite.
     *
     * @return list<int> IDs de veículos removidos
     */
    public function purgeOlderThan(int $seconds): array;
}
