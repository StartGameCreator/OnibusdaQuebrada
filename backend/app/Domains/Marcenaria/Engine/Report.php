<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Contas e exportação dos relatórios gerenciais (ADR-083), PHP puro: curva ABC, giro de estoque, totais por coluna e
 * CSV. Colunas têm tipo (text, int, num, money em centavos, pct, date AAAA-MM-DD) para formatar igual na tela, no CSV,
 * no Excel e na impressão.
 */
final class Report
{
    public const TYPES = ['text', 'int', 'num', 'money', 'pct', 'date'];

    /**
     * Curva ABC pelo valor (maior primeiro). A = até 80% acumulado, B = até 95%, C = o resto. O item que cruza o limite fica
     * na classe de cima (é ele que leva o acumulado até lá).
     *
     * @param  array<int, array{key:string|int, label:string, value:int}>  $items
     * @return array<int, array{key:string|int, label:string, value:int, share_pct:float, cumulative_pct:float, class:string}>
     */
    public static function abc(array $items, float $a = 80.0, float $b = 95.0): array
    {
        $items = array_values(array_filter($items, fn ($i) => $i['value'] > 0));
        usort($items, fn ($x, $y) => $y['value'] <=> $x['value'] ?: strcmp((string) $x['label'], (string) $y['label']));
        $total = array_sum(array_column($items, 'value'));
        if ($total <= 0) {
            return [];
        }
        $acc = 0;
        $out = [];
        foreach ($items as $i) {
            $before = $acc * 100 / $total;
            $acc += $i['value'];
            $cum = $acc * 100 / $total;
            $class = $before < $a ? 'A' : ($before < $b ? 'B' : 'C');
            $out[] = $i + ['share_pct' => round($i['value'] * 100 / $total, 2), 'cumulative_pct' => round($cum, 2), 'class' => $class];
        }

        return $out;
    }

    /**
     * Giro no período = saída ÷ estoque médio; cobertura em dias = estoque atual ÷ saída média diária.
     * Sem saída: giro 0 e cobertura null (parado). Estoque médio ≤ 0: giro null.
     *
     * @return array{turnover:?float, coverage_days:?int}
     */
    public static function turnover(float $out, float $avgStock, float $current, int $days): array
    {
        $daily = $days > 0 ? $out / $days : 0;

        return ['turnover' => $avgStock > 0 ? round($out / $avgStock, 2) : null, 'coverage_days' => $daily > 0 ? (int) floor(max(0, $current) / $daily) : null];
    }

    /** Soma das colunas money/int/num (as demais ficam vazias). @param array<int, array{key:string,label:string,type:string}> $cols */
    public static function totals(array $cols, array $rows): array
    {
        $t = [];
        foreach ($cols as $c) {
            if (in_array($c['type'], ['money', 'int', 'num'], true) && empty($c['no_total'])) {
                $s = 0;
                foreach ($rows as $r) {
                    $s += $r[$c['key']] ?? 0;
                }
                $t[$c['key']] = $c['type'] === 'num' ? round($s, 3) : (int) $s;
            }
        }

        return $t;
    }

    /** Valor como texto brasileiro (CSV e impressão). */
    public static function text(mixed $v, string $type): string
    {
        if ($v === null || $v === '') {
            return '';
        }

        return match ($type) {
            'money' => number_format(((int) $v) / 100, 2, ',', '.'),
            'pct' => number_format((float) $v, 1, ',', '.').'%',
            'num' => rtrim(rtrim(number_format((float) $v, 3, ',', '.'), '0'), ','),
            'int' => number_format((int) $v, 0, ',', '.'),
            'date' => preg_match('/^(\d{4})-(\d{2})-(\d{2})/', (string) $v, $m) ? "{$m[3]}/{$m[2]}/{$m[1]}" : (string) $v,
            default => (string) $v,
        };
    }

    /** CSV com ";" e BOM (abre direto no Excel brasileiro), linha de total e proteção contra fórmula. */
    public static function csv(string $title, array $cols, array $rows, ?array $totals): string
    {
        $out = [Workforce::cell($title), implode(';', array_map(fn ($c) => Workforce::cell($c['label'].($c['type'] === 'money' ? ' (R$)' : '')), $cols))];
        foreach ($rows as $r) {
            $out[] = implode(';', array_map(fn ($c) => self::csvCell($r[$c['key']] ?? null, $c['type']), $cols));
        }
        if ($totals) {
            $out[] = implode(';', array_map(fn ($c, $i) => $i === 0 ? 'Total' : (array_key_exists($c['key'], $totals) ? self::csvCell($totals[$c['key']], $c['type']) : ''), $cols, array_keys($cols)));
        }

        return "\u{FEFF}".implode("\r\n", $out)."\r\n";
    }

    private static function csvCell(mixed $v, string $type): string
    {
        $s = self::text($v, $type);

        return in_array($type, ['money', 'int', 'num', 'pct'], true) ? str_replace('.', '', $s) : Workforce::cell($s);
    }
}
