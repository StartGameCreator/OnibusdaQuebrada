<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Roteiro do dia (ADR-080, seção 29): sai da marcenaria e visita as paradas na ordem mais curta que encontrar —
 * vizinho mais próximo e depois melhorias locais (mover uma parada e inverter trechos) até não melhorar. Distância em linha
 * reta (haversine): é estimativa para ordenar, não trajeto de rua. Parada sem coordenada vai para o fim, na ordem dada.
 */
final class RoutePlan
{
    public static function km(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $r = 6371.0;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1.0, sqrt($a)));
    }

    /** @param list<array{lat: float, lng: float}> $pts ponto 0 = saída */
    private static function length(array $pts, array $order): float
    {
        $s = 0.0;
        $prev = 0;
        foreach ($order as $i) {
            $s += self::km($pts[$prev]['lat'], $pts[$prev]['lng'], $pts[$i]['lat'], $pts[$i]['lng']);
            $prev = $i;
        }

        return $s;
    }

    /**
     * @param  array{lat: float, lng: float}  $depot
     * @param  list<array{id: int|string, lat: ?float, lng: ?float}>  $stops
     * @return array{order: list<int|string>, legs_km: list<float>, total_km: float, unlocated: list<int|string>}
     */
    public static function plan(array $depot, array $stops): array
    {
        $loc = array_values(array_filter($stops, fn ($s) => $s['lat'] !== null && $s['lng'] !== null));
        $unloc = array_values(array_map(fn ($s) => $s['id'], array_filter($stops, fn ($s) => $s['lat'] === null || $s['lng'] === null)));
        $pts = array_merge([['lat' => $depot['lat'], 'lng' => $depot['lng']]], array_map(fn ($s) => ['lat' => (float) $s['lat'], 'lng' => (float) $s['lng']], $loc));
        $left = $loc ? range(1, count($loc)) : [];
        $order = [];
        $cur = 0;
        while ($left) {
            usort($left, fn ($a, $b) => self::km($pts[$cur]['lat'], $pts[$cur]['lng'], $pts[$a]['lat'], $pts[$a]['lng']) <=> self::km($pts[$cur]['lat'], $pts[$cur]['lng'], $pts[$b]['lat'], $pts[$b]['lng']));
            $cur = array_shift($left);
            $order[] = $cur;
        }
        $best = self::length($pts, $order);
        for ($round = 0, $improved = true; $improved && $round < 50; $round++) {
            $improved = false;
            $n = count($order);
            for ($i = 0; $i < $n; $i++) {           // mover uma parada
                for ($j = 0; $j < $n; $j++) {
                    if ($i === $j) {
                        continue;
                    }
                    $try = $order;
                    $x = array_splice($try, $i, 1);
                    array_splice($try, $j, 0, $x);
                    if (($l = self::length($pts, $try)) < $best - 1e-9) {
                        [$order, $best, $improved] = [$try, $l, true];
                    }
                }
            }
            for ($i = 0; $i < $n - 1; $i++) {       // inverter trecho
                for ($j = $i + 1; $j < $n; $j++) {
                    $try = array_merge(array_slice($order, 0, $i), array_reverse(array_slice($order, $i, $j - $i + 1)), array_slice($order, $j + 1));
                    if (($l = self::length($pts, $try)) < $best - 1e-9) {
                        [$order, $best, $improved] = [$try, $l, true];
                    }
                }
            }
        }
        $legs = [];
        $prev = 0;
        foreach ($order as $i) {
            $legs[] = round(self::km($pts[$prev]['lat'], $pts[$prev]['lng'], $pts[$i]['lat'], $pts[$i]['lng']), 1);
            $prev = $i;
        }

        return ['order' => array_merge(array_map(fn ($i) => $loc[$i - 1]['id'], $order), $unloc), 'legs_km' => $legs, 'total_km' => round($best, 1), 'unlocated' => $unloc];
    }
}
