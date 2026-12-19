<?php

namespace App\Domains\Tracking\Services;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Tracking\Data\PositionSample;
use Carbon\CarbonImmutable;

/**
 * Regras de qualidade de GPS. Sem dependência de framework: recebe a configuração no construtor.
 */
final class PositionValidator
{
    public const REJECT_INVALID_COORDINATE = 'invalid_coordinate';

    public const REJECT_LOW_ACCURACY = 'low_accuracy';

    public const REJECT_FUTURE_TIMESTAMP = 'future_timestamp';

    public const REJECT_TOO_OLD = 'too_old';

    public const REJECT_OUTSIDE_AREA = 'outside_operation_area';

    public const REJECT_IMPOSSIBLE_JUMP = 'impossible_jump';

    public const REJECT_SPEED_OUT_OF_RANGE = 'speed_out_of_range';

    public const REJECT_DUPLICATE = 'duplicate';

    public const FLAG_SUSPICIOUS_ACCURACY = 'suspicious_accuracy';

    /**
     * @param array{max_accuracy_m: float, max_speed_kmh: float, max_future_skew_s: int, max_sample_age_s: int,
     *              operation_bbox: array{south: float, west: float, north: float, east: float}} $config
     */
    public function __construct(private readonly array $config) {}

    /**
     * @param  array{lat: float, lng: float, recorded_at: CarbonImmutable}|null  $previous  última amostra aceita
     * @return array{accepted: bool, reason: ?string, flags: list<string>}
     */
    public function validate(PositionSample $sample, ?array $previous, CarbonImmutable $now): array
    {
        $flags = [];

        if (! Geo::isValidCoordinate($sample->lat, $sample->lng)) {
            return $this->reject(self::REJECT_INVALID_COORDINATE);
        }

        if ($sample->accuracyM !== null) {
            if ($sample->accuracyM > $this->config['max_accuracy_m']) {
                return $this->reject(self::REJECT_LOW_ACCURACY);
            }
            // GPS real quase nunca reporta precisão 0; comum em apps de localização falsa.
            if ($sample->accuracyM <= 0.0) {
                $flags[] = self::FLAG_SUSPICIOUS_ACCURACY;
            }
        }

        if ($sample->recordedAt->gt($now->addSeconds($this->config['max_future_skew_s']))) {
            return $this->reject(self::REJECT_FUTURE_TIMESTAMP);
        }

        if ($sample->recordedAt->lt($now->subSeconds($this->config['max_sample_age_s']))) {
            return $this->reject(self::REJECT_TOO_OLD);
        }

        if (! Geo::insideBox($sample->lat, $sample->lng, $this->config['operation_bbox'])) {
            return $this->reject(self::REJECT_OUTSIDE_AREA);
        }

        $speedLimit = $this->config['max_speed_kmh'];

        if ($sample->speedKmh !== null && ($sample->speedKmh < 0 || $sample->speedKmh > $speedLimit * 1.5)) {
            return $this->reject(self::REJECT_SPEED_OUT_OF_RANGE);
        }

        if ($previous !== null) {
            $seconds = abs($sample->recordedAt->getTimestamp() - $previous['recorded_at']->getTimestamp());
            $meters = Geo::distanceMeters($previous['lat'], $previous['lng'], $sample->lat, $sample->lng);

            if ($seconds === 0 && $meters < 1.0) {
                return $this->reject(self::REJECT_DUPLICATE);
            }

            // Tolerância: margem de erro da precisão somada antes de calcular velocidade implícita.
            $tolerance = max(30.0, (float) ($sample->accuracyM ?? 30.0));
            $effectiveMeters = max(0.0, $meters - $tolerance);
            $impliedKmh = $seconds > 0 ? ($effectiveMeters / $seconds) * 3.6 : ($effectiveMeters > 0 ? INF : 0.0);

            if ($impliedKmh > $speedLimit * 1.5) {
                return $this->reject(self::REJECT_IMPOSSIBLE_JUMP);
            }
        }

        return ['accepted' => true, 'reason' => null, 'flags' => $flags];
    }

    private function reject(string $reason): array
    {
        return ['accepted' => false, 'reason' => $reason, 'flags' => []];
    }
}
