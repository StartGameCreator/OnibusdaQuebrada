<?php

namespace App\Domains\Barbearia\Engine;

/**
 * Cupom de campanha (PHP puro). Tipos: percent (bp) ou fixed (centavos). Regras: ativo, dentro do período,
 * valor mínimo, limite total e por cliente. O desconto nunca passa do subtotal.
 */
final class Coupon
{
    /** @return array{ok: bool, cents: int, reason: ?string} */
    public static function apply(array $c, int $subtotalCents, int $now, int $usesByUser, int $usesTotal): array
    {
        $no = fn (string $r) => ['ok' => false, 'cents' => 0, 'reason' => $r];
        if (empty($c['active'])) {
            return $no('Cupom desativado.');
        }
        if (! empty($c['starts_at']) && $now < (int) $c['starts_at']) {
            return $no('Este cupom ainda não começou a valer.');
        }
        if (! empty($c['ends_at']) && $now > (int) $c['ends_at']) {
            return $no('Este cupom expirou.');
        }
        if ($subtotalCents < (int) ($c['min_cents'] ?? 0)) {
            return $no('Valor mínimo para este cupom: R$ '.number_format(((int) $c['min_cents']) / 100, 2, ',', '.').'.');
        }
        if (! empty($c['max_uses']) && $usesTotal >= (int) $c['max_uses']) {
            return $no('Este cupom já foi todo usado.');
        }
        if ($usesByUser >= max(1, (int) ($c['per_user'] ?? 1))) {
            return $no('Você já usou este cupom.');
        }
        $cents = match ($c['kind'] ?? '') {
            'percent' => intdiv($subtotalCents * max(0, min(10000, (int) $c['value'])), 10000),
            'fixed' => max(0, (int) $c['value']),
            default => throw new BbError('invalid_coupon', 'Tipo de cupom inválido.'),
        };

        return ['ok' => true, 'cents' => min($cents, $subtotalCents), 'reason' => null];
    }

    public static function normalizeCode(string $code): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code));
    }
}
