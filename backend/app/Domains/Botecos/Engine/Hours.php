<?php

namespace App\Domains\Botecos\Engine;

/**
 * Horário de funcionamento (PHP puro). Boteco vira a madrugada: faixa com fim menor que o início termina no dia
 * seguinte (18:00–02:00). Formato: {mon: [["18:00","02:00"]], …}; dia vazio = fechado; 24 h = 00:00–24:00.
 */
final class Hours
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    private const DAY = 1440;

    public static function toMin(string $hhmm): int
    {
        if ($hhmm === '24:00') {
            return self::DAY;
        }
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m)) {
            throw new BtError('invalid_time', "Horário inválido: {$hhmm}. Use HH:MM.");
        }

        return (int) $m[1] * 60 + (int) $m[2];
    }

    public static function fmt(int $min): string
    {
        return $min === self::DAY ? '24:00' : sprintf('%02d:%02d', intdiv($min % self::DAY, 60), $min % 60);
    }

    public static function normalizeWeek(array $week): array
    {
        $out = [];
        foreach (self::DAYS as $d) {
            $ranges = $week[$d] ?? [];
            if (! is_array($ranges) || count($ranges) > 3) {
                throw new BtError('invalid_week', 'Use no máximo 3 faixas de horário por dia.');
            }
            $list = [];
            foreach ($ranges as $r) {
                if (! is_array($r) || count($r) !== 2 || ! is_string($r[0] ?? null) || ! is_string($r[1] ?? null)) {
                    throw new BtError('invalid_week', 'Cada faixa precisa de abertura e fechamento.');
                }
                [$a, $b] = [self::toMin($r[0]), self::toMin($r[1])];
                if ($a === $b || $a === self::DAY) {
                    throw new BtError('invalid_week', 'Abertura e fechamento iguais. Para 24 horas, use 00:00 até 24:00.');
                }
                $list[] = [$a, $b < $a ? $b + self::DAY : $b];
            }
            usort($list, fn ($x, $y) => $x[0] <=> $y[0]);
            for ($i = 1; $i < count($list); $i++) {
                if ($list[$i][0] < $list[$i - 1][1]) {
                    throw new BtError('invalid_week', 'Há faixas de horário sobrepostas no mesmo dia.');
                }
            }
            $out[$d] = array_map(fn ($r) => [self::fmt($r[0]), self::fmt($r[1])], $list);
        }

        return $out;
    }

    /** @return list<array{0:int,1:int}> faixas do dia; fim acima de 1440 = madrugada seguinte */
    private static function ranges(array $week, string $day): array
    {
        return array_map(function ($r) {
            [$a, $b] = [self::toMin($r[0]), self::toMin($r[1])];

            return [$a, $b <= $a ? $b + self::DAY : $b];
        }, $week[$day] ?? []);
    }

    private static function shift(string $day, int $n): string
    {
        return self::DAYS[(array_search($day, self::DAYS, true) + $n + 7) % 7];
    }

    /**
     * Situação num dia e minuto: aberto (e até quando) ou fechado (e quando abre, nos próximos 7 dias).
     *
     * @return array{open: bool, until: ?string, next_day: ?string, next_at: ?string}
     */
    public static function status(array $week, string $day, int $minute): array
    {
        foreach ([[self::shift($day, -1), $minute + self::DAY], [$day, $minute]] as [$d, $m]) {
            foreach (self::ranges($week, $d) as [$a, $b]) {
                if ($m >= $a && $m < $b) {
                    return ['open' => true, 'until' => self::fmt($b), 'next_day' => null, 'next_at' => null];
                }
            }
        }
        for ($i = 0; $i <= 7; $i++) {
            $d = self::shift($day, $i);
            foreach (self::ranges($week, $d) as [$a]) {
                if ($i > 0 || $a > $minute) {
                    return ['open' => false, 'until' => null, 'next_day' => $d, 'next_at' => self::fmt($a)];
                }
            }
        }

        return ['open' => false, 'until' => null, 'next_day' => null, 'next_at' => null];
    }
}
