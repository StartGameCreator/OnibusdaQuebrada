<?php

namespace App\Domains\Mecanica\Engine;

use App\Domains\Barbearia\Engine\Slots;

/**
 * Horários livres da oficina num dia (PHP puro, em minutos do dia).
 *
 * Um horário só é oferecido quando o serviço cabe inteiro na janela de trabalho, sem almoço nem bloqueio, quando ainda
 * há vaga simultânea e quando existe um recurso livre de cada tipo exigido (mecânico, elevador, box, equipamento).
 * O intervalo entre agendamentos vale dos dois lados. Fim é exclusivo: 9h–10h e 10h–11h não se cruzam.
 *
 * $day = [windows => [[ini,fim]], busy => [[ini,fim]] (oficina inteira), bookings => [[ini, fim, [ids de recurso]]],
 *         resource_busy => [id => [[ini,fim]]], resources => [id => tipo], capacity, buffer, daily_limit|null]
 */
final class Planner
{
    /** @return list<int> inícios livres */
    public static function starts(array $day, int $duration, array $needs, int $step, int $notBefore = 0): array
    {
        if ($duration < 15 || $duration > 720) {
            throw new MeError('invalid_duration', 'O tempo reservado vai de 15 minutos a 12 horas.');
        }
        if (self::full($day)) {
            return [];
        }
        $out = [];
        foreach (Slots::subtract($day['windows'], $day['busy']) as [$s, $e]) {
            for ($t = $s; $t + $duration <= $e; $t += $step) {
                if ($t >= $notBefore && self::assign($day, $t, $duration, $needs) !== null) {
                    $out[] = $t;
                }
            }
        }

        return $out;
    }

    /** Reserva um início específico: ids dos recursos escolhidos ou null se não couber. */
    public static function reserve(array $day, int $start, int $duration, array $needs, int $notBefore = 0): ?array
    {
        if ($start < $notBefore || self::full($day)) {
            return null;
        }
        foreach (Slots::subtract($day['windows'], $day['busy']) as [$s, $e]) {
            if ($start >= $s && $start + $duration <= $e) {
                return self::assign($day, $start, $duration, $needs);
            }
        }

        return null;
    }

    private static function full(array $day): bool
    {
        return ($day['daily_limit'] ?? null) !== null && count($day['bookings']) >= $day['daily_limit'];
    }

    /** @return list<int>|null */
    private static function assign(array $day, int $start, int $duration, array $needs): ?array
    {
        $end = $start + $duration;
        $buffer = (int) ($day['buffer'] ?? 0);
        $near = array_values(array_filter($day['bookings'], fn ($b) => Slots::overlaps($start, $end + $buffer, $b[0], $b[1] + $buffer)));
        if (self::peak($near, $buffer) >= max(1, (int) ($day['capacity'] ?? 1))) {
            return null;
        }
        $taken = array_fill_keys(array_merge([], ...array_map(fn ($b) => $b[2] ?? [], $near)), true);
        $picked = [];
        foreach ($needs as $kind => $n) {
            $free = [];
            foreach ($day['resources'] as $id => $k) {
                if ($k !== $kind || isset($taken[$id])) {
                    continue;
                }
                foreach ($day['resource_busy'][$id] ?? [] as [$a, $b]) {
                    if (Slots::overlaps($start, $end, $a, $b)) {
                        continue 2;
                    }
                }
                $free[] = $id;
            }
            if (count($free) < $n) {
                return null;
            }
            array_push($picked, ...array_slice($free, 0, $n));
        }

        return $picked;
    }

    /** Quantos atendimentos acontecem ao mesmo tempo no pior momento (o intervalo conta como ocupado). */
    private static function peak(array $bookings, int $buffer): int
    {
        $max = 0;
        foreach ($bookings as $b) {
            $max = max($max, count(array_filter($bookings, fn ($x) => $x[0] <= $b[0] && $b[0] < $x[1] + $buffer)));
        }

        return $max;
    }
}
