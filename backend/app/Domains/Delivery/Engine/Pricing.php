<?php

namespace App\Domains\Delivery\Engine;

/** Preço do item com variações e adicionais (PHP puro, centavos). O servidor sempre recalcula: preço do navegador não vale. */
final class Pricing
{
    public const RULES = ['sum' => 'Soma os escolhidos', 'max' => 'Cobra o mais caro', 'average' => 'Média dos escolhidos'];

    /**
     * O menos que se paga além do preço base por causa das escolhas obrigatórias, para a vitrine não mostrar R$ 0,00.
     *
     * @param  iterable<array{min:int, pricing:string, options: iterable<array{price_cents:int, max_qty:int}>}>  $groups
     * @return array{extra:int, varies:bool}
     */
    public static function from(iterable $groups): array
    {
        $extra = 0;
        $varies = false;
        foreach ($groups as $g) {
            if ($g['min'] < 1) {
                continue;
            }
            $prices = [];
            foreach ($g['options'] as $o) {
                array_push($prices, ...array_fill(0, max(1, min($g['min'], $o['max_qty'])), $o['price_cents']));
            }
            sort($prices);
            $varies = $varies || ($prices && end($prices) !== $prices[0]);
            $pick = array_slice($prices, 0, $g['min']);
            $extra += ! $pick ? 0 : match ($g['pricing']) {
                'max' => max($pick),
                'average' => (int) round(array_sum($pick) / count($pick)),
                default => array_sum($pick),
            };
        }

        return ['extra' => $extra, 'varies' => $varies];
    }

    /**
     * @param  array{price:int, groups: list<array{id:int, name:string, min:int, max:int, pricing:string, options: list<array{id:int, name:string, price:int, max_qty:int}>}>}  $product
     * @param  array<int,int>  $picked  id da opção => quantidade
     * @return array{unit:int, options: list<array{group:string, name:string, qty:int, price_cents:int}>}
     */
    public static function unit(array $product, array $picked): array
    {
        $picked = array_filter($picked, fn ($q) => $q > 0);
        $unit = $product['price'];
        $lines = [];
        foreach ($product['groups'] as $g) {
            $qty = 0;
            $sum = 0;
            $top = 0;
            foreach ($g['options'] as $o) {
                $n = $picked[$o['id']] ?? 0;
                if (! $n) {
                    continue;
                }
                unset($picked[$o['id']]);
                if ($n > $o['max_qty']) {
                    throw new DlError('option_limit', "“{$o['name']}” aceita no máximo {$o['max_qty']}.");
                }
                $qty += $n;
                $sum += $n * $o['price'];
                $top = max($top, $o['price']);
                $lines[] = ['id' => $o['id'], 'group' => $g['name'], 'name' => $o['name'], 'qty' => $n, 'price_cents' => $o['price']];
            }
            if ($qty < $g['min']) {
                throw new DlError('option_required', $g['min'] === 1 ? "Escolha uma opção em “{$g['name']}”." : "Escolha pelo menos {$g['min']} em “{$g['name']}”.");
            }
            if ($qty > $g['max']) {
                throw new DlError('option_limit', "Escolha no máximo {$g['max']} em “{$g['name']}”.");
            }
            $unit += match ($g['pricing']) {
                'max' => $top,
                'average' => $qty ? (int) round($sum / $qty) : 0,
                default => $sum,
            };
        }
        if ($picked) {
            throw new DlError('option_gone', 'Uma das opções escolhidas não está mais disponível. Monte o item de novo.');
        }

        return ['unit' => $unit, 'options' => $lines];
    }
}
