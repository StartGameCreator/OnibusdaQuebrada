<?php

namespace App\Domains\Marcenaria\Engine;

/** Chão de fábrica (ADR-077): tempo executado, custo de retrabalho e causas recorrentes. PHP puro. */
final class ShopFloor
{
    /**
     * Minutos trabalhados pelos eventos (start/resume abrem, pause/finish fecham). Operação em andamento conta até $now.
     *
     * @param  list<array{0: string, 1: int}>  $events  [tipo, segundos]
     */
    public static function minutes(array $events, int $now): int
    {
        $open = null;
        $sec = 0;
        foreach ($events as [$kind, $at]) {
            if (in_array($kind, ['start', 'resume'], true)) {
                $open ??= $at;
            } elseif (in_array($kind, ['pause', 'finish'], true) && $open !== null) {
                $sec += max(0, $at - $open);
                $open = null;
            } elseif ($kind === 'reopen') {
                $open = null;
            }
        }
        if ($open !== null) {
            $sec += max(0, $now - $open);
        }

        return intdiv($sec + 30, 60);
    }

    /**
     * Custo de uma não conformidade: material perdido (área da peça × custo da chapa pela área, ou preço por m²),
     * mão de obra do retrabalho (minutos × custo/hora da máquina) e gastos extras. Sem preço → "complete" falso, nunca estimado.
     */
    public static function reworkCost(?int $pieceAreaMm2, ?int $sheetAreaMm2, ?int $sheetCostCents, ?int $m2Cents, int $minutes, ?int $hourlyCents, int $extraCents): array
    {
        $complete = true;
        $material = 0;
        if ($pieceAreaMm2) {
            if ($sheetCostCents !== null && $sheetAreaMm2) {
                $material = intdiv($pieceAreaMm2 * $sheetCostCents + $sheetAreaMm2 - 1, $sheetAreaMm2);
            } elseif ($m2Cents !== null) {
                $material = intdiv($pieceAreaMm2 * $m2Cents + 999_999, 1_000_000);
            } else {
                $complete = false;
            }
        }
        $labor = 0;
        if ($minutes > 0) {
            if ($hourlyCents !== null) {
                $labor = intdiv($minutes * $hourlyCents + 59, 60);
            } else {
                $complete = false;
            }
        }

        return ['material' => $material, 'labor' => $labor, 'extra' => max(0, $extraCents), 'total' => $material + $labor + max(0, $extraCents), 'complete' => $complete];
    }

    /**
     * Pareto das causas: quantidade, custo, participação e acumulado (ordenado por quantidade, depois custo).
     *
     * @param  list<array{cause: string, cost: int}>  $rows
     */
    public static function pareto(array $rows): array
    {
        $by = [];
        foreach ($rows as $r) {
            $by[$r['cause']]['count'] = ($by[$r['cause']]['count'] ?? 0) + 1;
            $by[$r['cause']]['cost'] = ($by[$r['cause']]['cost'] ?? 0) + $r['cost'];
        }
        uksort($by, fn ($a, $b) => [$by[$b]['count'], $by[$b]['cost'], $a] <=> [$by[$a]['count'], $by[$a]['cost'], $b]);
        $total = count($rows);
        $acc = 0;
        $out = [];
        foreach ($by as $cause => $x) {
            $acc += $x['count'];
            $out[] = ['cause' => $cause, 'count' => $x['count'], 'cost_cents' => $x['cost'], 'share_pct' => round($x['count'] * 100 / $total, 1), 'cumulative_pct' => round($acc * 100 / $total, 1)];
        }

        return $out;
    }
}
