<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Sugestão de compra (ADR-076, seção 19): quanto comprar de cada item para voltar ao estoque máximo (ou mínimo),
 * contando o que já está pedido e não chegou. Saldo negativo = comprometido por projeto já liberado. PHP puro.
 * O MRP completo (necessidade por data, seção 21) vem na Fase 4.
 */
final class PurchaseNeeds
{
    /** Quantidade a pedir (0 = não precisa). Unidades inteiras (chapa, un, kit) arredondam para cima. */
    public static function suggest(float $qty, ?float $min, ?float $max, float $pending, bool $integer): float
    {
        $available = $qty + $pending;
        if ($min === null) { // sem mínimo: só cobre o que já está comprometido (saldo negativo)
            if ($available >= 0) {
                return 0.0;
            }
            $need = -$available;
        } else {
            if ($available >= $min) {
                return 0.0;
            }
            $need = max($max ?? $min, $min) - $available;
        }

        return $integer ? (float) ceil($need - 1e-9) : ceil($need * 1000 - 1e-6) / 1000;
    }

    /** Situação do pedido de compra pelas quantidades recebidas. */
    public static function receiptStatus(array $ordered, array $received): string
    {
        $any = false;
        $all = true;
        foreach ($ordered as $i => $q) {
            $r = (float) ($received[$i] ?? 0);
            $any = $any || $r > 0;
            $all = $all && $r + 1e-9 >= (float) $q;
        }

        return $all ? 'received' : ($any ? 'partial' : 'open');
    }
}
