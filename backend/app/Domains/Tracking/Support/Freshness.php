<?php

namespace App\Domains\Tracking\Support;

use Carbon\CarbonInterface;

/**
 * Classifica a confiabilidade temporal de uma posição. Mesma regra do frontend
 * (frontend/src/modules/maps/freshness.ts).
 */
final class Freshness
{
    public const LIVE = 'live';

    public const DELAYED = 'delayed';

    public const STALE = 'stale';

    public const OFFLINE_REPLAY = 'offline_replay';

    public static function classify(CarbonInterface $recordedAt, bool $offlineReplay = false, ?CarbonInterface $now = null): string
    {
        $age = ($now ?? now())->getTimestamp() - $recordedAt->getTimestamp();
        $limits = config('onibus.tracking.freshness', ['live' => 30, 'delayed' => 120]);

        if ($age > $limits['delayed']) {
            return self::STALE;
        }
        if ($offlineReplay) {
            return self::OFFLINE_REPLAY;
        }

        return $age <= $limits['live'] ? self::LIVE : self::DELAYED;
    }
}
