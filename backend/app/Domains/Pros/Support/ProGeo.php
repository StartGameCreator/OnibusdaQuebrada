<?php

namespace App\Domains\Pros\Support;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Tracking\Exceptions\TrackingException;

/**
 * Pontos para calcular distância no Profissionais: GPS gravado (3 casas, ~110 m) ou, sem ele,
 * o centro do município do IBGE. Coordenadas nunca vão para a API pública, só a distância em km.
 */
final class ProGeo
{
    /** Limites aproximados do território brasileiro. */
    public static function inBrazil(float $lat, float $lng): bool
    {
        return $lat >= -34.0 && $lat <= 5.5 && $lng >= -74.2 && $lng <= -28.6;
    }

    public static function round(float $v): float
    {
        return round($v, 3);
    }

    /** Valida um ponto informado e confere se bate com o município escolhido (até $maxKm do centro). @return array{0: float, 1: float}|null */
    public static function checked(mixed $lat, mixed $lng, ?int $municipalityId, int $maxKm = 60): ?array
    {
        if ($lat === null || $lng === null || $lat === '' || $lng === '') {
            return null;
        }
        $lat = (float) $lat;
        $lng = (float) $lng;
        if (! self::inBrazil($lat, $lng)) {
            throw new TrackingException('gps_outside', 'A posição GPS está fora do Brasil. Tente de novo ou deixe sem GPS.', 422);
        }
        if ($municipalityId && ($m = Municipality::find($municipalityId, ['id', 'name', 'center_lat', 'center_lng'])) && $m->center_lat !== null) {
            $d = ProCatalog::km($lat, $lng, (float) $m->center_lat, (float) $m->center_lng);
            if ($d > $maxKm) {
                throw new TrackingException('gps_far', "A posição GPS está a ~".round($d)." km de {$m->name}. Confira o município ou use o GPS no local de atendimento.", 422);
            }
        }

        return [self::round($lat), self::round($lng)];
    }

    /** Ponto efetivo: GPS gravado ou centro do município. @return array{0: float, 1: float}|null */
    public static function point(?float $lat, ?float $lng, ?Municipality $m): ?array
    {
        if ($lat !== null && $lng !== null) {
            return [$lat, $lng];
        }

        return $m && $m->center_lat !== null ? [(float) $m->center_lat, (float) $m->center_lng] : null;
    }

    public static function distance(?array $a, ?array $b): ?float
    {
        return $a && $b ? ProCatalog::km($a[0], $a[1], $b[0], $b[1]) : null;
    }
}
