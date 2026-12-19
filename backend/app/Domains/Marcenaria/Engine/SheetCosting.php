<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Custo de chapas e sobras (ADR-076, seções 17, 18 e 26). PHP puro, centavos e mm².
 * Regra contra custo em dobro: quando uma chapa vira peças + sobras, a sobra leva a fração do custo da chapa pela área
 * (para baixo) e o projeto fica com o resto — a soma é sempre o custo da chapa. Quando a sobra é usada em outro
 * projeto, o custo dela vai junto (não se paga de novo a chapa).
 */
final class SheetCosting
{
    /** @return array{offcuts: list<int>, consumed: int} */
    public static function split(int $sheetCost, int $sheetArea, array $offcutAreas): array
    {
        if ($sheetArea <= 0 || $sheetCost < 0 || array_sum($offcutAreas) > $sheetArea) {
            throw new EngineError('invalid_split', 'Áreas das sobras maiores que a chapa.');
        }
        $off = array_map(fn ($a) => intdiv($sheetCost * (int) $a, $sheetArea), array_values($offcutAreas));

        return ['offcuts' => $off, 'consumed' => $sheetCost - array_sum($off)];
    }

    /** Custo médio ponderado depois de uma entrada. Saldo zero ou negativo: vale o custo da entrada. */
    public static function weightedAverage(float $qty, ?int $avg, float $inQty, int $inUnitCost): int
    {
        if ($inQty <= 0) {
            return (int) ($avg ?? $inUnitCost);
        }
        if ($qty <= 0 || $avg === null) {
            return $inUnitCost;
        }

        return (int) round(($qty * $avg + $inQty * $inUnitCost) / ($qty + $inQty));
    }

    /** Economia com reaproveitamento: quanto custaria a mesma área em material novo menos o custo já atribuído à sobra. */
    public static function savings(int $areaMm2, int $priceM2Cents, int $attributedCost): array
    {
        $avoided = intdiv($areaMm2 * $priceM2Cents + 999_999, 1_000_000);

        return ['avoided_cents' => $avoided, 'net_cents' => $avoided - $attributedCost];
    }
}
