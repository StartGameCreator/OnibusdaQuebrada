<?php

namespace App\Domains\Geolocation\Support;

/** Cálculos geodésicos simples (WGS84, esfera de raio médio). */
final class Geo
{
    public const EARTH_RADIUS_M = 6_371_008.8;

    /** Distância em metros entre dois pontos (fórmula de haversine). */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dPhi = deg2rad($lat2 - $lat1);
        $dLambda = deg2rad($lng2 - $lng1);

        $a = sin($dPhi / 2) ** 2 + cos($phi1) * cos($phi2) * sin($dLambda / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1.0, sqrt($a)));
    }

    /** Rumo inicial em graus (0 = norte, sentido horário). */
    public static function bearing(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $phi1 = deg2rad($lat1);
        $phi2 = deg2rad($lat2);
        $dLambda = deg2rad($lng2 - $lng1);

        $y = sin($dLambda) * cos($phi2);
        $x = cos($phi1) * sin($phi2) - sin($phi1) * cos($phi2) * cos($dLambda);

        return fmod(rad2deg(atan2($y, $x)) + 360.0, 360.0);
    }

    /** Ponto a uma distância e rumo a partir de outro. Retorna [lat, lng]. */
    public static function destination(float $lat, float $lng, float $bearingDeg, float $distanceM): array
    {
        $delta = $distanceM / self::EARTH_RADIUS_M;
        $theta = deg2rad($bearingDeg);
        $phi1 = deg2rad($lat);
        $lambda1 = deg2rad($lng);

        $phi2 = asin(sin($phi1) * cos($delta) + cos($phi1) * sin($delta) * cos($theta));
        $lambda2 = $lambda1 + atan2(sin($theta) * sin($delta) * cos($phi1), cos($delta) - sin($phi1) * sin($phi2));

        return [rad2deg($phi2), fmod(rad2deg($lambda2) + 540.0, 360.0) - 180.0];
    }

    /** @param array{south: float, west: float, north: float, east: float} $bbox */
    public static function insideBox(float $lat, float $lng, array $bbox): bool
    {
        return $lat >= $bbox['south'] && $lat <= $bbox['north']
            && $lng >= $bbox['west'] && $lng <= $bbox['east'];
    }

    /**
     * Menor distância (m) de um ponto a uma polilinha GeoJSON ([[lng, lat], ...]).
     * Projeção equirretangular local — precisa o bastante para distâncias urbanas (< 50 km).
     */
    public static function distanceToPolylineMeters(float $lat, float $lng, array $coords): float
    {
        if (count($coords) === 0) {
            return INF;
        }
        if (count($coords) === 1) {
            return self::distanceMeters($lat, $lng, $coords[0][1], $coords[0][0]);
        }

        $kx = cos(deg2rad($lat)) * 111_320;
        $ky = 110_574;
        $best = INF;

        for ($i = 0; $i < count($coords) - 1; $i++) {
            $ax = ($coords[$i][0] - $lng) * $kx;
            $ay = ($coords[$i][1] - $lat) * $ky;
            $bx = ($coords[$i + 1][0] - $lng) * $kx;
            $by = ($coords[$i + 1][1] - $lat) * $ky;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $len2 = $dx * $dx + $dy * $dy;
            $t = $len2 > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / $len2)) : 0.0;
            $px = $ax + $t * $dx;
            $py = $ay + $t * $dy;
            $best = min($best, sqrt($px * $px + $py * $py));
        }

        return $best;
    }

    /**
     * Projeta um ponto na polilinha ([[lng, lat], ...]).
     * Retorna a distância percorrida ao longo da linha até a projeção, o afastamento lateral e o
     * comprimento total, todos em metros.
     *
     * @return array{along: float, offset: float, length: float}
     */
    public static function projectOnPolyline(float $lat, float $lng, array $coords): array
    {
        $n = count($coords);
        if ($n < 2) {
            return ['along' => 0.0, 'offset' => $n ? self::distanceMeters($lat, $lng, $coords[0][1], $coords[0][0]) : INF, 'length' => 0.0];
        }

        $kx = cos(deg2rad($lat)) * 111_320;
        $ky = 110_574;
        $best = ['along' => 0.0, 'offset' => INF];
        $walked = 0.0;

        for ($i = 0; $i < $n - 1; $i++) {
            $ax = ($coords[$i][0] - $lng) * $kx;
            $ay = ($coords[$i][1] - $lat) * $ky;
            $bx = ($coords[$i + 1][0] - $lng) * $kx;
            $by = ($coords[$i + 1][1] - $lat) * $ky;
            $dx = $bx - $ax;
            $dy = $by - $ay;
            $segLen = sqrt($dx * $dx + $dy * $dy);
            $t = $segLen > 0 ? max(0.0, min(1.0, -($ax * $dx + $ay * $dy) / ($segLen * $segLen))) : 0.0;
            $px = $ax + $t * $dx;
            $py = $ay + $t * $dy;
            $off = sqrt($px * $px + $py * $py);
            if ($off < $best['offset']) {
                $best = ['along' => $walked + $t * $segLen, 'offset' => $off];
            }
            $walked += $segLen;
        }

        return [...$best, 'length' => $walked];
    }

    public static function isValidCoordinate(float $lat, float $lng): bool
    {
        return $lat >= -90 && $lat <= 90 && $lng >= -180 && $lng <= 180 && ! ($lat == 0.0 && $lng == 0.0);
    }

    private const GEOHASH_ALPHABET = '0123456789bcdefghjkmnpqrstuvwxyz';

    /** Geohash de um ponto (precisão 5 ≈ 4,9 km; 6 ≈ 1,2 × 0,6 km). */
    public static function geohash(float $lat, float $lng, int $precision = 6): string
    {
        $latR = [-90.0, 90.0];
        $lngR = [-180.0, 180.0];
        $hash = '';
        $bit = 0;
        $ch = 0;
        $even = true;
        while (strlen($hash) < $precision) {
            $range = $even ? $lngR : $latR;
            $v = $even ? $lng : $lat;
            $mid = ($range[0] + $range[1]) / 2;
            if ($v >= $mid) {
                $ch |= 1 << (4 - $bit);
                $range[0] = $mid;
            } else {
                $range[1] = $mid;
            }
            if ($even) {
                $lngR = $range;
            } else {
                $latR = $range;
            }
            $even = ! $even;
            if (++$bit === 5) {
                $hash .= self::GEOHASH_ALPHABET[$ch];
                $bit = 0;
                $ch = 0;
            }
        }

        return $hash;
    }

    /** Centro de uma célula geohash: [lat, lng]. */
    public static function geohashCenter(string $hash): array
    {
        $latR = [-90.0, 90.0];
        $lngR = [-180.0, 180.0];
        $even = true;
        foreach (str_split(strtolower($hash)) as $c) {
            $idx = strpos(self::GEOHASH_ALPHABET, $c);
            if ($idx === false) {
                break;
            }
            for ($b = 4; $b >= 0; $b--) {
                $on = ($idx >> $b) & 1;
                if ($even) {
                    $mid = ($lngR[0] + $lngR[1]) / 2;
                    $lngR[$on ? 0 : 1] = $mid;
                } else {
                    $mid = ($latR[0] + $latR[1]) / 2;
                    $latR[$on ? 0 : 1] = $mid;
                }
                $even = ! $even;
            }
        }

        return [($latR[0] + $latR[1]) / 2, ($lngR[0] + $lngR[1]) / 2];
    }
}
