<?php

namespace App\Domains\Delivery\Engine;

/** Notas em centésimos (PHP puro). */
final class Rating
{
    public const STORE = ['quality' => 'Qualidade dos produtos', 'service' => 'Atendimento', 'prep' => 'Tempo de preparo', 'packaging' => 'Embalagem', 'value' => 'Custo-benefício'];

    public const COURIER = ['courtesy' => 'Educação', 'punctuality' => 'Pontualidade', 'care' => 'Cuidado com o pedido'];

    /** Média das notas de 1 a 5: 5, 4, 4 → 433. */
    public static function score(array $criteria, array $s): int
    {
        $sum = 0;
        foreach ($criteria as $k => $label) {
            $v = $s[$k] ?? null;
            if (! is_int($v) || $v < 1 || $v > 5) {
                throw new DlError('invalid_score', "Dê de 1 a 5 estrelas em {$label}.");
            }
            $sum += $v;
        }

        return (int) round($sum * 100 / count($criteria));
    }
}
