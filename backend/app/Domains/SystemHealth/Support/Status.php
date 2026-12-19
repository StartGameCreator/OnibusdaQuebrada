<?php

namespace App\Domains\SystemHealth\Support;

/** Estados de uma verificação, do melhor para o pior. "info" não entra no estado geral. */
final class Status
{
    public const OK = 'ok';

    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    public const UNKNOWN = 'unknown';

    public const INFO = 'info';

    private const RANK = [self::INFO => -1, self::OK => 0, self::UNKNOWN => 1, self::WARNING => 2, self::CRITICAL => 3];

    /** Compara com [atenção, crítico]. $higherIsWorse=false para "dias até vencer" etc. */
    public static function threshold(?float $value, array $limits, bool $higherIsWorse = true): string
    {
        if ($value === null) {
            return self::UNKNOWN;
        }
        [$warn, $crit] = $limits;
        if ($higherIsWorse) {
            return $value >= $crit ? self::CRITICAL : ($value >= $warn ? self::WARNING : self::OK);
        }

        return $value <= $crit ? self::CRITICAL : ($value <= $warn ? self::WARNING : self::OK);
    }

    public static function worst(iterable $statuses): string
    {
        $w = self::OK;
        foreach ($statuses as $s) {
            if ((self::RANK[$s] ?? 0) > self::RANK[$w]) {
                $w = $s;
            }
        }

        return $w;
    }
}
