<?php

namespace App\Domains\Delivery\Engine;

/**
 * Descontos do pedido (PHP puro): promoção automática da loja, cupom e pontos, sempre dizendo quem paga (loja, plataforma
 * ou os dois). Regra: vale uma promoção automática (a maior); cupom e pontos só somam com ela se o cupom deixar.
 */
final class Discounts
{
    public const KINDS = ['percent' => 'Porcentagem', 'fixed' => 'Valor fixo', 'free_delivery' => 'Entrega grátis'];

    /** Desconto de uma regra sobre a base (produtos) e a entrega. */
    public static function amount(array $r, int $base, int $delivery): int
    {
        return match ($r['kind']) {
            'percent' => min($base, isset($r['max']) ? $r['max'] : PHP_INT_MAX, intdiv($base * min(10000, $r['value']) + 5000, 10000)),
            'fixed' => min($base, $r['value']),
            'free_delivery' => min($delivery, isset($r['max']) ? $r['max'] : PHP_INT_MAX),
            default => 0,
        };
    }

    /**
     * @param  list<array{product_id:int, total:int}>  $items
     * @param  list<array{id:int, name:string, kind:string, value:int, min:int, product_ids:?array}>  $promotions  já filtradas por dia e horário
     * @param  ?array{id:int, code:string, kind:string, value:int, max:?int, min:int, stackable:bool, platform_share_bp:int}  $coupon
     * @param  ?array{points:int, cents:int}  $reward  pontos que a pessoa quer usar
     * @return array{store:int, platform:int, lines:list<array{type:string, id:?int, label:string, on:string, cents:int, store_cents:int, platform_cents:int}>, points:int, dropped:list<string>}
     */
    public static function apply(array $items, int $delivery, array $promotions, ?array $coupon, ?array $reward): array
    {
        $subtotal = array_sum(array_column($items, 'total'));
        $lines = [];
        $dropped = [];
        $left = $subtotal;        // produtos ainda sem desconto
        $ship = $delivery;
        $take = function (string $type, ?int $id, string $label, bool $onShip, int $cents, int $shareBp) use (&$lines, &$left, &$ship) {
            $cents = min($cents, $onShip ? $ship : $left);
            if ($cents <= 0) {
                return;
            }
            $platform = intdiv($cents * $shareBp + 5000, 10000);
            $lines[] = ['type' => $type, 'id' => $id, 'label' => $label, 'on' => $onShip ? 'delivery' : 'items', 'cents' => $cents, 'store_cents' => $cents - $platform, 'platform_cents' => $platform];
            $onShip ? $ship -= $cents : $left -= $cents;
        };

        if ($coupon && $subtotal < $coupon['min']) {
            throw new DlError('coupon_minimum', 'Este cupom vale para pedidos a partir de '.self::brl($coupon['min']).' em produtos.');
        }
        $best = null;
        foreach ($promotions as $p) {
            $base = $p['product_ids'] === null ? $subtotal : array_sum(array_map(fn ($i) => in_array($i['product_id'], $p['product_ids'], true) ? $i['total'] : 0, $items));
            if ($subtotal < $p['min'] || $base <= 0) {
                continue;
            }
            $v = self::amount($p, $base, $delivery);
            if ($v > ($best['cents'] ?? 0)) {
                $best = ['cents' => $v, 'p' => $p];
            }
        }
        $couponValue = $coupon ? self::amount($coupon, $subtotal, $delivery) : 0;
        // Sem acúmulo, vale o maior dos dois: o cliente nunca perde por digitar um cupom
        if ($best && $coupon && ! $coupon['stackable']) {
            if ($couponValue >= $best['cents']) {
                $dropped[] = "A promoção “{$best['p']['name']}” não soma com este cupom.";
                $best = null;
            } else {
                $dropped[] = "A promoção “{$best['p']['name']}” dá um desconto maior que o cupom, então ficou no lugar dele.";
                $coupon = null;
            }
        }
        if ($best) {
            $take('promotion', $best['p']['id'], $best['p']['name'], $best['p']['kind'] === 'free_delivery', $best['cents'], 0);
        }
        if ($coupon) {
            $take('coupon', $coupon['id'], $coupon['code'], $coupon['kind'] === 'free_delivery', self::amount($coupon, $left, $ship), $coupon['platform_share_bp']);
        }
        $points = 0;
        if ($reward) {
            if ($coupon && ! $coupon['stackable']) {
                $dropped[] = 'Os pontos não somam com este cupom e continuam guardados.';
            } elseif ($left > 0) {
                $take('loyalty', null, "{$reward['points']} pontos", false, $reward['cents'], 0);
                $points = $reward['points'];
            }
        }

        return ['store' => array_sum(array_column($lines, 'store_cents')), 'platform' => array_sum(array_column($lines, 'platform_cents')), 'lines' => $lines, 'points' => $points, 'dropped' => $dropped];
    }

    /** A promoção vale neste dia e horário? Faixa que vira a madrugada conta no dia em que começou. */
    public static function runsNow(?array $days, ?string $from, ?string $to, string $today, string $yesterday, string $now): bool
    {
        $day = $today;
        if ($from !== null && $to !== null) {
            if (! Freight::inWindow($now, $from, $to)) {
                return false;
            }
            $day = $from > $to && $now < $to ? $yesterday : $today;
        }

        return ! $days || in_array($day, $days, true);
    }

    public static function brl(int $cents): string
    {
        return 'R$ '.number_format($cents / 100, 2, ',', '.');
    }
}
