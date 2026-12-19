<?php

namespace App\Domains\Marcenaria\Engine;

/** Preço de um projeto digital (ADR-068): comissão em pontos-base com mínimo, ambos vindos do banco. Centavos, arredonda para cima. */
final class DigitalSale
{
    public static function price(int $priceCents, ?int $commissionBp, ?int $minCents): array
    {
        if ($priceCents <= 0) {
            throw new EngineError('price_invalid', 'Preço do projeto digital precisa ser maior que zero.');
        }
        $bp = max(0, (int) $commissionBp);
        $min = max(0, (int) $minCents);
        $pct = $bp > 0 ? intdiv($priceCents * $bp + 9999, 10000) : 0;
        $commission = ($bp > 0 || $min > 0) ? min($priceCents, max($min, $pct)) : 0;

        return ['total_cents' => $priceCents, 'commission_cents' => $commission, 'commission_bp' => $bp, 'seller_receives_cents' => $priceCents - $commission];
    }
}
