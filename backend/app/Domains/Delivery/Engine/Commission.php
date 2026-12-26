<?php

namespace App\Domains\Delivery\Engine;

/**
 * Comissão da plataforma (PHP puro). A regra mais específica vence: loja, plano, categoria, geral; dentro do mesmo nível,
 * a condição promocional vence a comum. Sem regra cadastrada a comissão é zero: nada é cobrado sem configuração.
 * Base: produtos menos o desconto pago pela loja. Taxa de entrega fica fora.
 */
final class Commission
{
    private const ORDER = ['store' => 0, 'plan' => 1, 'category' => 2, 'global' => 3];

    /** @param list<array{id:int, scope:string, name:string, percent_bp:int, fixed_cents:int, promo:bool}> $rules já filtradas por loja e data */
    public static function pick(array $rules): ?array
    {
        usort($rules, fn ($a, $b) => [self::ORDER[$a['scope']], $a['promo'] ? 0 : 1, -$a['id']] <=> [self::ORDER[$b['scope']], $b['promo'] ? 0 : 1, -$b['id']]);

        return $rules[0] ?? null;
    }

    public static function base(int $subtotal, int $storeDiscountOnItems): int
    {
        return max(0, $subtotal - $storeDiscountOnItems);
    }

    public static function amount(?array $rule, int $base): int
    {
        return $rule && $base > 0 ? min($base, intdiv($base * $rule['percent_bp'] + 5000, 10000) + $rule['fixed_cents']) : 0;
    }
}
