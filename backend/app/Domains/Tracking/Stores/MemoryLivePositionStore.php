<?php

namespace App\Domains\Tracking\Stores;

use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;

/** Implementação em memória para testes e desenvolvimento sem Redis. */
final class MemoryLivePositionStore implements LivePositionStore
{
    /** @var array<int, LivePosition> */
    private array $positions = [];

    public function put(LivePosition $position): void
    {
        $this->positions[$position->vehicleId] = $position;
    }

    public function get(int $vehicleId): ?LivePosition
    {
        return $this->positions[$vehicleId] ?? null;
    }

    public function all(?int $lineId = null): array
    {
        return array_values(array_filter(
            $this->positions,
            fn (LivePosition $p) => $lineId === null || $p->lineId === $lineId,
        ));
    }

    public function forget(int $vehicleId): void
    {
        unset($this->positions[$vehicleId]);
    }

    public function purgeOlderThan(int $seconds): array
    {
        $limit = now()->subSeconds($seconds);
        $removed = [];
        foreach ($this->positions as $id => $p) {
            if ($p->recordedAt->lt($limit)) {
                unset($this->positions[$id]);
                $removed[] = $id;
            }
        }

        return $removed;
    }
}
