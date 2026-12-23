<?php

namespace App\Domains\Tracking\Support;

use App\Domains\Geolocation\Support\Geo;

/**
 * Monta o trajeto de um sentido a partir das posições de várias viagens reais. Sem banco e sem relógio.
 * Um ponto só entra no trajeto se a maioria das viagens do mesmo sentido também passou por ali: desvio de um dia,
 * ida até a garagem e erro de GPS ficam de fora.
 */
final class RouteTrace
{
    /** Viagens que passam a até esta distância (m) contam como o mesmo caminho. */
    private const SAME_PATH_M = 80;

    private const MAX_ACCURACY_M = 50;

    private const MIN_STEP_M = 25;

    /** Buraco maior que isto (m ou s) corta a viagem: não ligar pontos distantes em linha reta. */
    private const MAX_GAP_M = 1200;

    private const MAX_GAP_S = 300;

    private const SIMPLIFY_M = 8;

    /**
     * Limpa uma operação e devolve o primeiro percurso dela, sem a volta quando o motorista não trocou o sentido.
     *
     * @param  list<array{lat: float, lng: float, accuracy: ?float, at: int}>  $points  em ordem de horário (at em segundos)
     * @return list<array{0: float, 1: float}> [[lng, lat], ...]
     */
    public static function trip(array $points, float $minLengthM): array
    {
        $segments = [[]];
        $last = null;
        foreach ($points as $p) {
            if (($p['accuracy'] ?? 0) > self::MAX_ACCURACY_M) {
                continue;
            }
            if ($last) {
                $step = Geo::distanceMeters($last['lat'], $last['lng'], $p['lat'], $p['lng']);
                if ($step < self::MIN_STEP_M) {
                    $last['at'] = $p['at']; // parado no ponto ou no trânsito: não é buraco

                    continue;
                }
                if ($step > self::MAX_GAP_M || $p['at'] - $last['at'] > self::MAX_GAP_S) {
                    $segments[] = [];
                }
            }
            $segments[array_key_last($segments)][] = [$p['lng'], $p['lat']];
            $last = $p;
        }
        usort($segments, fn (array $a, array $b) => self::length($b) <=> self::length($a));
        $trip = self::firstLeg($segments[0]);

        return self::length($trip) >= $minLengthM ? $trip : [];
    }

    /**
     * Trajeto confirmado por pelo menos $minTrips viagens, ou null se elas ainda não bastam ou não concordam.
     *
     * @param  list<list<array{0: float, 1: float}>>  $trips
     * @return array{coordinates: list<array{0: float, 1: float}>, trips: int}|null
     */
    public static function consensus(array $trips, int $minTrips, float $minLengthM): ?array
    {
        $best = null;
        foreach ($trips as $i => $candidate) {
            $same = [];
            foreach ($trips as $j => $other) {
                if ($i !== $j && ($hits = self::hits($candidate, $other)) !== null) {
                    $same[] = $hits;
                }
            }
            if (count($same) + 1 < $minTrips) {
                continue;
            }
            // Maioria das viagens que fazem este caminho, contando a própria candidata
            $ok = array_map(fn (int $k) => (1 + count(array_filter($same, fn (array $h) => $h[$k]))) * 2 > count($same) + 1, array_keys($candidate));
            $first = array_search(true, $ok, true);
            if ($first === false) {
                continue;
            }
            $end = array_key_last(array_filter($ok));
            $path = array_slice($candidate, $first, $end - $first + 1);
            $share = count(array_filter($ok)) / count($path);
            $length = self::length($path);
            if ($share < 0.9 || $length < $minLengthM) {
                continue; // esta viagem fez um desvio no meio: outra candidata representa melhor a linha
            }
            $score = $length * $share * (count($same) + 1);
            if (! $best || $score > $best['score']) {
                $best = ['score' => $score, 'coordinates' => $path, 'trips' => count($same) + 1];
            }
        }

        return $best ? ['coordinates' => self::simplify($best['coordinates']), 'trips' => $best['trips']] : null;
    }

    /** A viagem ainda segue o trajeto já cadastrado? */
    public static function follows(array $route, array $trip): bool
    {
        return self::hits($route, $trip, 0.8) !== null;
    }

    public static function length(array $coords): float
    {
        $m = 0.0;
        for ($i = 1, $n = count($coords); $i < $n; $i++) {
            $m += Geo::distanceMeters($coords[$i - 1][1], $coords[$i - 1][0], $coords[$i][1], $coords[$i][0]);
        }

        return $m;
    }

    /**
     * Quais pontos de $path a outra viagem também percorreu; null se ela faz outro caminho ou o sentido contrário.
     *
     * @return list<bool>|null
     */
    private static function hits(array $path, array $other, float $minShare = 0.6): ?array
    {
        $hits = [];
        $along = [];
        foreach ($path as [$lng, $lat]) {
            $p = Geo::projectOnPolyline($lat, $lng, $other);
            $hits[] = $hit = $p['offset'] <= self::SAME_PATH_M;
            if ($hit) {
                $along[] = $p['along'];
            }
        }
        if (count($along) < 2 || count($along) < count($path) * $minShare) {
            return null;
        }
        $forward = 0;
        for ($i = 1, $n = count($along); $i < $n; $i++) {
            $forward += $along[$i] <=> $along[$i - 1];
        }

        return $forward > 0 ? $hits : null;
    }

    /** Corta a volta feita na mesma operação. Linha circular, que volta por outras ruas, fica inteira. */
    private static function firstLeg(array $path): array
    {
        if (count($path) < 4) {
            return $path;
        }
        $fromStart = array_map(fn (array $p) => Geo::distanceMeters($path[0][1], $path[0][0], $p[1], $p[0]), $path);
        $max = max($fromStart);
        $far = 0;
        while ($fromStart[$far] < $max * 0.97) {
            $far++;
        }
        // Avança até o ponto mais distante desta mesma chegada
        while (isset($fromStart[$far + 1]) && $fromStart[$far + 1] > $fromStart[$far]) {
            $far++;
        }
        $end = $far;
        while (isset($path[$end + 1]) && $fromStart[$end] > 150) {
            $end++;
        }
        $way = array_slice($path, 0, $far + 1);
        $back = array_slice($path, $far + 1, $end - $far);
        $repeated = count(array_filter($back, fn (array $p) => Geo::distanceToPolylineMeters($p[1], $p[0], $way) <= self::SAME_PATH_M));

        return $back && $repeated >= count($back) * 0.5 ? $way : array_slice($path, 0, $end + 1);
    }

    /** Douglas-Peucker sem recursão. */
    private static function simplify(array $path): array
    {
        $keep = [0 => true, count($path) - 1 => true];
        $stack = [[0, count($path) - 1]];
        while ($stack) {
            [$a, $b] = array_pop($stack);
            $worst = 0.0;
            $at = null;
            for ($i = $a + 1; $i < $b; $i++) {
                $d = Geo::distanceToPolylineMeters($path[$i][1], $path[$i][0], [$path[$a], $path[$b]]);
                if ($d > $worst) {
                    [$worst, $at] = [$d, $i];
                }
            }
            if ($at !== null && $worst > self::SIMPLIFY_M) {
                $keep[$at] = true;
                array_push($stack, [$a, $at], [$at, $b]);
            }
        }
        ksort($keep);

        return array_map(fn (int $i) => [round($path[$i][0], 6), round($path[$i][1], 6)], array_keys($keep));
    }
}
