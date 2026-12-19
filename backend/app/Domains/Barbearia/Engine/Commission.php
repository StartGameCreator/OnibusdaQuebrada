<?php

namespace App\Domains\Barbearia\Engine;

/**
 * Comissão do caixa (PHP puro, centavos inteiros).
 * O desconto da venda é repartido entre os itens na proporção do valor (o resto vai para o último item), e a
 * comissão de cada item é calculada sobre o valor líquido, com arredondamento para baixo (a sobra fica com a casa).
 * Item: {kind: service|product, total_cents, member_id|null, bp (pontos-base: 4000 = 40%)}.
 */
final class Commission
{
    public static function split(array $items, int $discountCents): array
    {
        $gross = array_sum(array_map(fn ($i) => max(0, (int) $i['total_cents']), $items));
        if ($discountCents < 0 || $discountCents > $gross) {
            throw new BbError('invalid_discount', 'O desconto não pode ser maior que o total da venda.');
        }
        $left = $discountCents;
        $n = count($items);
        $out = [];
        foreach (array_values($items) as $k => $i) {
            $total = max(0, (int) $i['total_cents']);
            $share = $k === $n - 1 ? $left : ($gross > 0 ? intdiv($total * $discountCents, $gross) : 0);
            $share = min($share, $total, $left);
            $left -= $share;
            $net = $total - $share;
            $bp = max(0, min(10000, (int) ($i['bp'] ?? 0)));
            $out[] = $i + ['discount_cents' => $share, 'net_cents' => $net,
                'commission_cents' => ! empty($i['member_id']) ? intdiv($net * $bp, 10000) : 0];
        }
        if ($left > 0) {   // itens zerados no fim: joga o resto onde couber
            foreach ($out as &$o) {
                $take = min($left, $o['net_cents']);
                if ($take > 0) {
                    $o['discount_cents'] += $take;
                    $o['net_cents'] -= $take;
                    $o['commission_cents'] = ! empty($o['member_id']) ? intdiv($o['net_cents'] * max(0, min(10000, (int) ($o['bp'] ?? 0))), 10000) : 0;
                    $left -= $take;
                }
            }
            unset($o);
        }

        return $out;
    }

    /** Resumo por barbeiro: [{member_id, services, products, net_cents, commission_cents}] */
    public static function byMember(array $lines): array
    {
        $acc = [];
        foreach ($lines as $l) {
            if (empty($l['member_id'])) {
                continue;
            }
            $m = (int) $l['member_id'];
            $acc[$m] ??= ['member_id' => $m, 'services' => 0, 'products' => 0, 'net_cents' => 0, 'commission_cents' => 0];
            $acc[$m][$l['kind'] === 'product' ? 'products' : 'services'] += (int) ($l['qty'] ?? 1);
            $acc[$m]['net_cents'] += (int) $l['net_cents'];
            $acc[$m]['commission_cents'] += (int) $l['commission_cents'];
        }
        ksort($acc);

        return array_values($acc);
    }
}
