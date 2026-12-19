<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Lista de materiais (BOM) com custo de material (ADR-065). Preços só do catálogo da marcenaria; o que não tem preço
 * aparece em "missing_prices" e não entra no total. Dinheiro em centavos, arredondado para cima por linha.
 */
final class Bom
{
    /**
     * @param  list<array{material: array{id?: int, name: string, price_sheet_cents?: ?int, price_m2_cents?: ?int}, sheets: int, sheet_area_mm2: int}>  $sheets
     * @param  array<string, array{name: string, price_m_cents?: ?int}>  $edges  por espessura da fita ("0.45", "1.00")
     * @param  array<string, array{name?: string, price_cents?: ?int}>  $hardware  por chave do motor
     */
    public function build(array $result, array $sheets, array $edges = [], array $hardware = [], int $edgeWastePct = 10): array
    {
        $lines = [];
        $missing = [];
        foreach ($sheets as $s) {
            $m = $s['material'];
            $cost = null;
            if (($m['price_sheet_cents'] ?? null) !== null) {
                $cost = $m['price_sheet_cents'] * $s['sheets'];
            } elseif (($m['price_m2_cents'] ?? null) !== null) {
                $cost = intdiv($s['sheet_area_mm2'] * $m['price_m2_cents'] + 999_999, 1_000_000);
            }
            $lines[] = ['type' => 'sheet', 'name' => $m['name'], 'material_id' => $m['id'] ?? null, 'quantity' => $s['sheets'], 'unit' => 'chapa', 'total_cents' => $cost];
            if ($cost === null) {
                $missing[] = $m['name'];
            }
        }
        foreach ($result['totals']['edge_m'] ?? [] as $th => $meters) {
            $cm = (int) ceil(round($meters * 100 * (100 + $edgeWastePct) / 100, 6));
            $e = $edges[$th] ?? ['name' => 'Fita de borda '.str_replace('.', ',', (string) (float) $th).' mm'];
            $price = $e['price_m_cents'] ?? null;
            $cost = $price !== null ? intdiv($cm * $price + 99, 100) : null;
            $lines[] = ['type' => 'edge', 'name' => $e['name'], 'quantity' => $cm / 100, 'unit' => 'm', 'note' => "inclui {$edgeWastePct}% de perda", 'total_cents' => $cost];
            if ($cost === null) {
                $missing[] = $e['name'];
            }
        }
        foreach ($result['hardware'] ?? [] as $h) {
            $p = $hardware[$h['key']] ?? [];
            $price = $p['price_cents'] ?? null;
            $cost = $price !== null ? $price * $h['quantity'] : null;
            $lines[] = ['type' => 'hardware', 'key' => $h['key'], 'name' => $p['name'] ?? $h['name'], 'quantity' => $h['quantity'], 'unit' => 'un', 'total_cents' => $cost];
            if ($cost === null) {
                $missing[] = $p['name'] ?? $h['name'];
            }
        }
        $known = array_sum(array_map(fn ($l) => $l['total_cents'] ?? 0, $lines));

        return ['lines' => $lines, 'known_total_cents' => $known, 'missing_prices' => array_values(array_unique($missing)), 'complete' => $missing === []];
    }
}
