<?php

namespace App\Domains\Tracking\Stores;

use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use Illuminate\Redis\Connections\Connection;

/**
 * Hash Redis `onibus:live:vehicles` => {vehicle_id: json}. Expiração feita pelo scheduler
 * (HEXPIRE só existe a partir do Redis 7.4).
 */
final class RedisLivePositionStore implements LivePositionStore
{
    private const KEY = 'onibus:live:vehicles';

    public function __construct(private readonly Connection $redis) {}

    public function put(LivePosition $position): void
    {
        $this->redis->command('hset', [self::KEY, (string) $position->vehicleId, json_encode($position->toArray())]);
    }

    public function get(int $vehicleId): ?LivePosition
    {
        $raw = $this->redis->command('hget', [self::KEY, (string) $vehicleId]);

        return $raw ? LivePosition::fromArray(json_decode($raw, true)) : null;
    }

    public function all(?int $lineId = null): array
    {
        $rows = $this->redis->command('hgetall', [self::KEY]) ?: [];
        $out = [];
        foreach ($rows as $raw) {
            $p = LivePosition::fromArray(json_decode($raw, true));
            if ($lineId === null || $p->lineId === $lineId) {
                $out[] = $p;
            }
        }

        return $out;
    }

    public function forget(int $vehicleId): void
    {
        $this->redis->command('hdel', [self::KEY, (string) $vehicleId]);
    }

    public function purgeOlderThan(int $seconds): array
    {
        $limit = now()->subSeconds($seconds);
        $removed = [];
        foreach ($this->all() as $p) {
            if ($p->recordedAt->lt($limit)) {
                $this->forget($p->vehicleId);
                $removed[] = $p->vehicleId;
            }
        }

        return $removed;
    }
}
