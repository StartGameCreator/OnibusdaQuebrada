<?php

namespace App\Domains\Barbearia\Engine;

/**
 * Horários livres de um barbeiro num dia (PHP puro, em minutos do dia).
 * Janela de trabalho = horário da barbearia ∩ horário do barbeiro; tira bloqueios e atendimentos; o serviço
 * precisa caber inteiro numa janela. Nada de horário inventado: sem janela, sem horário.
 */
final class Slots
{
    public const DAYS = ['mon', 'tue', 'wed', 'thu', 'fri', 'sat', 'sun'];

    public static function toMin(string $hhmm): int
    {
        if (! preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $hhmm, $m) && $hhmm !== '24:00') {
            throw new BbError('invalid_time', "Horário inválido: {$hhmm}. Use HH:MM.");
        }

        return $hhmm === '24:00' ? 1440 : (int) $m[1] * 60 + (int) $m[2];
    }

    public static function fmt(int $min): string
    {
        return sprintf('%02d:%02d', intdiv($min, 60), $min % 60);
    }

    /**
     * Valida e normaliza a semana: {mon: [["09:00","12:00"],["13:00","19:00"]], …}; dia ausente = fechado.
     * Faixas ordenadas, sem sobreposição, início < fim.
     */
    public static function normalizeWeek(array $week): array
    {
        $out = [];
        foreach (self::DAYS as $d) {
            $ranges = $week[$d] ?? [];
            if (! is_array($ranges)) {
                throw new BbError('invalid_week', 'Horários da semana em formato inválido.');
            }
            $list = [];
            foreach ($ranges as $r) {
                if (! is_array($r) || count($r) !== 2) {
                    throw new BbError('invalid_week', 'Cada faixa precisa de início e fim.');
                }
                [$a, $b] = [self::toMin((string) $r[0]), self::toMin((string) $r[1])];
                if ($a >= $b) {
                    throw new BbError('invalid_week', 'O horário de início precisa ser antes do fim ('.self::fmt($a).'–'.self::fmt($b).').');
                }
                $list[] = [$a, $b];
            }
            usort($list, fn ($x, $y) => $x[0] <=> $y[0]);
            for ($i = 1; $i < count($list); $i++) {
                if ($list[$i][0] < $list[$i - 1][1]) {
                    throw new BbError('invalid_week', 'Faixas de horário sobrepostas no mesmo dia.');
                }
            }
            if (count($list) > 4) {
                throw new BbError('invalid_week', 'No máximo 4 faixas por dia.');
            }
            $out[$d] = array_map(fn ($r) => [self::fmt($r[0]), self::fmt($r[1])], $list);
        }

        return $out;
    }

    /** @return list<array{0:int,1:int}> faixas do dia em minutos */
    public static function day(array $week, string $dow): array
    {
        return array_map(fn ($r) => [self::toMin($r[0]), self::toMin($r[1])], $week[$dow] ?? []);
    }

    /** Interseção de duas listas de faixas ordenadas. */
    public static function intersect(array $a, array $b): array
    {
        $out = [];
        foreach ($a as [$a1, $a2]) {
            foreach ($b as [$b1, $b2]) {
                $s = max($a1, $b1);
                $e = min($a2, $b2);
                if ($s < $e) {
                    $out[] = [$s, $e];
                }
            }
        }
        usort($out, fn ($x, $y) => $x[0] <=> $y[0]);

        return $out;
    }

    /** Tira as faixas ocupadas (atendimentos, bloqueios) das janelas. */
    public static function subtract(array $windows, array $busy): array
    {
        usort($busy, fn ($x, $y) => $x[0] <=> $y[0]);
        $out = [];
        foreach ($windows as [$s, $e]) {
            $cur = $s;
            foreach ($busy as [$b1, $b2]) {
                if ($b2 <= $cur || $b1 >= $e) {
                    continue;
                }
                if ($b1 > $cur) {
                    $out[] = [$cur, min($b1, $e)];
                }
                $cur = max($cur, $b2);
                if ($cur >= $e) {
                    break;
                }
            }
            if ($cur < $e) {
                $out[] = [$cur, $e];
            }
        }

        return $out;
    }

    /**
     * Inícios possíveis (minutos) para um serviço de $duration, no passo $step, não antes de $notBefore.
     * O início é alinhado ao passo a partir do começo de cada janela.
     */
    public static function starts(array $free, int $duration, int $step, int $notBefore = 0): array
    {
        if ($duration < 5 || $duration > 600) {
            throw new BbError('invalid_duration', 'Duração do serviço fora do limite (5 a 600 minutos).');
        }
        $step = max(5, min(60, $step));
        $out = [];
        foreach ($free as [$s, $e]) {
            for ($t = $s; $t + $duration <= $e; $t += $step) {
                if ($t >= $notBefore) {
                    $out[] = $t;
                }
            }
        }

        return array_values(array_unique($out));
    }

    /** Atalho: horários livres do barbeiro no dia, já formatados. */
    public static function available(array $shopWeek, array $memberWeek, string $dow, array $busy, int $duration, int $step, int $notBefore = 0): array
    {
        $win = self::intersect(self::day($shopWeek, $dow), self::day($memberWeek, $dow));

        return array_map([self::class, 'fmt'], self::starts(self::subtract($win, $busy), $duration, $step, $notBefore));
    }

    /** Duas faixas se cruzam? (fim exclusivo: 10:00–10:30 e 10:30–11:00 não conflitam) */
    public static function overlaps(int $a1, int $a2, int $b1, int $b2): bool
    {
        return $a1 < $b2 && $b1 < $a2;
    }
}
