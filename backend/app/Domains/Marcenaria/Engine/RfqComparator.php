<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Compara respostas de fornecedores para a mesma cotação (ADR-068). PHP puro e determinístico.
 * O total de cada linha é recalculado aqui (preço unitário × quantidade, arredondado para cima ao centavo):
 * o total informado pelo fornecedor não é usado para comparar.
 */
final class RfqComparator
{
    /** Centavos de uma linha: quantidade com até 3 casas, arredonda para cima. */
    public static function line(int $unitCents, float $quantity): int
    {
        $milli = (int) round($quantity * 1000);

        return intdiv($unitCents * $milli + 999, 1000);
    }

    /**
     * @param  list<array{key:string,name:string,quantity:float|int,unit:string}>  $items
     * @param  list<array{id:int,supplier:string,delivery_days:?int,items:array<string,array{unit_price_cents:?int,available:bool}>}>  $responses
     */
    public function compare(array $items, array $responses): array
    {
        $rows = [];
        $best = [];
        foreach ($responses as $r) {
            $covered = 0;
            $total = 0;
            $lines = [];
            foreach ($items as $it) {
                $x = $r['items'][$it['key']] ?? null;
                $ok = $x && ($x['available'] ?? false) && isset($x['unit_price_cents']) && $x['unit_price_cents'] !== null && $x['unit_price_cents'] >= 0;
                if ($ok) {
                    $cents = self::line((int) $x['unit_price_cents'], (float) $it['quantity']);
                    $covered++;
                    $total += $cents;
                    $lines[$it['key']] = $cents;
                    $b = $best[$it['key']] ?? null;
                    // menor preço; empate: menor prazo, depois menor id (estável)
                    if (! $b || $cents < $b['cents'] || ($cents === $b['cents'] && ($r['delivery_days'] ?? PHP_INT_MAX) < $b['days']) || ($cents === $b['cents'] && ($r['delivery_days'] ?? PHP_INT_MAX) === $b['days'] && $r['id'] < $b['id'])) {
                        $best[$it['key']] = ['id' => $r['id'], 'cents' => $cents, 'days' => $r['delivery_days'] ?? PHP_INT_MAX];
                    }
                } else {
                    $lines[$it['key']] = null;
                }
            }
            $rows[] = ['id' => $r['id'], 'supplier' => $r['supplier'], 'delivery_days' => $r['delivery_days'] ?? null, 'covered' => $covered, 'of' => count($items),
                'complete' => $covered === count($items), 'total_cents' => $total, 'lines' => $lines];
        }
        $complete = array_values(array_filter($rows, fn ($r) => $r['complete']));
        usort($complete, fn ($a, $b) => [$a['total_cents'], $a['delivery_days'] ?? PHP_INT_MAX, $a['id']] <=> [$b['total_cents'], $b['delivery_days'] ?? PHP_INT_MAX, $b['id']]);
        $single = $complete[0] ?? null;
        $splitTotal = array_sum(array_map(fn ($b) => $b['cents'], $best));
        $missing = array_values(array_map(fn ($i) => $i['key'], array_filter($items, fn ($i) => ! isset($best[$i['key']]))));
        $fastest = $complete;
        usort($fastest, fn ($a, $b) => [$a['delivery_days'] ?? PHP_INT_MAX, $a['total_cents'], $a['id']] <=> [$b['delivery_days'] ?? PHP_INT_MAX, $b['total_cents'], $b['id']]);

        return [
            'responses' => $rows,
            'best_by_item' => array_map(fn ($b) => ['response_id' => $b['id'], 'cents' => $b['cents']], $best),
            'cheapest_complete' => $single ? ['response_id' => $single['id'], 'total_cents' => $single['total_cents']] : null,
            'fastest_complete' => $fastest ? ['response_id' => $fastest[0]['id'], 'delivery_days' => $fastest[0]['delivery_days']] : null,
            'split' => ['total_cents' => $splitTotal, 'complete' => ! $missing, 'missing' => $missing,
                'savings_vs_single_cents' => $single && ! $missing ? $single['total_cents'] - $splitTotal : null],
        ];
    }

    /** Itens da cotação a partir das linhas da lista de materiais (sem preços da marcenaria). */
    public static function itemsFromBom(array $lines): array
    {
        $out = [];
        foreach ($lines as $l) {
            $type = $l['type'] ?? 'other';
            if (! in_array($type, ['sheet', 'edge', 'hardware'], true) || ($l['quantity'] ?? 0) <= 0) {
                continue;
            }
            $key = match ($type) {
                'sheet' => 'sheet:'.($l['material_id'] ?? md5($l['name'])),
                'hardware' => 'hw:'.($l['key'] ?? md5($l['name'])),
                default => 'edge:'.substr(md5($l['name']), 0, 10),
            };
            $out[] = ['key' => $key, 'type' => $type, 'ref_id' => $type === 'sheet' ? ($l['material_id'] ?? null) : null, 'engine_key' => $type === 'hardware' ? ($l['key'] ?? null) : null,
                'name' => (string) $l['name'], 'quantity' => round((float) $l['quantity'], 3), 'unit' => (string) ($l['unit'] ?? 'un')];
        }

        return $out;
    }
}
