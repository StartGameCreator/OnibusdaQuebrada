<?php

namespace App\Domains\Marcenaria\Engine;

use DateTimeImmutable;

/**
 * Contas da gestão de pessoas (ADR-081), PHP puro: duração e sobreposição de apontamentos, horas disponíveis no
 * período, custo de mão de obra (sem custo/hora = não calculado), validade de documentos e treinamentos, e a
 * planilha de conferência para a folha (CSV com separador ";" e proteção contra fórmula).
 */
final class Workforce
{
    /** Minutos entre "HH:MM" de início e fim no mesmo dia; fim antes do início ou mais de 16 h é erro. */
    public static function minutes(string $start, string $end): int
    {
        $p = fn (string $s) => preg_match('/^([01]\d|2[0-3]):([0-5]\d)(:\d\d)?$/', $s, $m) ? (int) $m[1] * 60 + (int) $m[2] : throw new EngineError('bad_time', "Horário inválido: {$s}.");
        $d = $p($end) - $p($start);
        if ($d <= 0) {
            throw new EngineError('bad_interval', 'O fim precisa ser depois do início (no mesmo dia).');
        }
        if ($d > 960) {
            throw new EngineError('too_long', 'Apontamento acima de 16 horas: divida em mais de um.');
        }

        return $d;
    }

    /**
     * Intervalos do mesmo dia que se sobrepõem a [start, end). Encostar (10:00–11:00 e 11:00–12:00) não é sobreposição.
     *
     * @param  array<int, array{id:int|string, start:?string, end:?string}>  $others
     * @return array<int, int|string> ids em conflito
     */
    public static function overlaps(string $start, string $end, array $others): array
    {
        $out = [];
        foreach ($others as $o) {
            if (! $o['start'] || ! $o['end']) {
                continue;
            }
            if (substr($o['start'], 0, 5) < substr($end, 0, 5) && substr($start, 0, 5) < substr($o['end'], 0, 5)) {
                $out[] = $o['id'];
            }
        }

        return $out;
    }

    /** Minutos disponíveis no período pelos dias de trabalho da marcenaria (1 = segunda … 7 = domingo). */
    public static function available(string $from, string $to, array $workdays, int $dayMinutes): int
    {
        $d = new DateTimeImmutable($from);
        $end = new DateTimeImmutable($to);
        $n = 0;
        while ($d <= $end) {
            if (in_array((int) $d->format('N'), $workdays, true)) {
                $n++;
            }
            $d = $d->modify('+1 day');
        }

        return $n * $dayMinutes;
    }

    /** Custo das horas (arredonda o centavo para cima); sem custo/hora informado devolve null. */
    public static function laborCost(int $minutes, ?int $hourlyCents): ?int
    {
        if ($minutes <= 0) {
            return 0;
        }

        return $hourlyCents === null ? null : intdiv($minutes * $hourlyCents + 59, 60);
    }

    /** Ocupação em pontos-base (0–10000+) das horas apontadas sobre as disponíveis; null se não há disponível. */
    public static function utilizationBp(int $logged, int $available): ?int
    {
        return $available > 0 ? intdiv($logged * 10000 + intdiv($available, 2), $available) : null;
    }

    /** ok | expiring (até $days dias) | expired | none (sem validade). */
    public static function validity(?string $expiresOn, string $today, int $days = 30): string
    {
        if (! $expiresOn) {
            return 'none';
        }
        if ($expiresOn < $today) {
            return 'expired';
        }

        return (int) (new DateTimeImmutable($today))->diff(new DateTimeImmutable($expiresOn))->format('%a') <= $days ? 'expiring' : 'ok';
    }

    /** Uma célula para planilha: aspas, separador e proteção contra fórmula (=, +, -, @ no início). */
    public static function cell(string|int|null $v): string
    {
        if ($v === null) {
            return '';
        }
        $s = (string) $v;
        if (! is_int($v) && $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $s = "'".$s;
        }

        return preg_match('/[;"\n\r]/', $s) ? '"'.str_replace('"', '""', $s).'"' : $s;
    }

    /**
     * Conferência para a folha do mês (só valores aprovados). Horas em "H:MM"; dinheiro em reais com vírgula.
     *
     * @param  array<int, array{name:string, payroll_ref:?string, document_masked:?string, minutes:int, bonus_cents:int, reimbursement_cents:int}>  $rows
     */
    public static function payrollCsv(string $month, array $rows): string
    {
        $money = fn (int $c) => number_format($c / 100, 2, ',', '');
        $out = ["Mês;Colaborador;Matrícula;Documento;Horas apontadas;Bonificações (R$);Reembolsos (R$)"];
        foreach ($rows as $r) {
            $out[] = implode(';', [self::cell($month), self::cell($r['name']), self::cell($r['payroll_ref']), self::cell($r['document_masked']),
                intdiv($r['minutes'], 60).':'.str_pad((string) ($r['minutes'] % 60), 2, '0', STR_PAD_LEFT), $money($r['bonus_cents']), $money($r['reimbursement_cents'])]);
        }

        return "\u{FEFF}".implode("\r\n", $out)."\r\n";
    }
}
