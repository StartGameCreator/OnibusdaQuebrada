<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Orçamento (ADR-066), PHP puro, tudo em centavos inteiros e arredondado para cima por etapa:
 *   custo = materiais (com preço do catálogo) + serviços (mão de obra, projeto, montagem, frete…)
 *   + custos indiretos (% sobre o custo) + margem (% sobre custo + indiretos) − desconto
 *   + imposto "por dentro" (preço = líquido ÷ (1 − alíquota)).
 * A comissão da plataforma é informativa para a marcenaria (sai do valor recebido, pelo split): não muda o preço.
 * Material sem preço impede o orçamento — o sistema não inventa custo.
 */
final class QuoteCalculator
{
    public const KINDS = ['labor', 'design', 'assembly', 'transport', 'travel', 'finishing', 'cutting', 'drilling', 'machining', 'fee'];

    /**
     * @param  list<array{kind: string, description: string, quantity: float|int|string, unit: string, total_cents: ?int}>  $materials  linhas da lista de materiais
     * @param  list<array{kind: string, description: string, quantity: float|int|string, unit: string, unit_price_cents: int}>  $services
     * @param  array{overhead_bp?: int, margin_bp?: int, discount_cents?: int, tax_bp?: int, commission_bp?: int, commission_min_cents?: int}  $p
     */
    public function calculate(array $materials, array $services, array $p = []): array
    {
        $errors = [];
        $items = [];
        $pos = 0;
        $cost = 0;
        foreach ($materials as $m) {
            if (($m['total_cents'] ?? null) === null) {
                $errors[] = ['code' => 'missing_price', 'message' => "Sem preço no catálogo: {$m['description']}."];

                continue;
            }
            $qm = self::milli($m['quantity']);
            $total = (int) $m['total_cents'];
            $items[] = ['kind' => $m['kind'], 'description' => mb_substr($m['description'], 0, 200), 'quantity' => $qm / 1000, 'unit' => mb_substr($m['unit'], 0, 8),
                'unit_price_cents' => $qm > 0 ? intdiv($total * 1000 + $qm - 1, $qm) : $total, 'total_cents' => $total, 'position' => $pos++];
            $cost += $total;
        }
        foreach ($services as $s) {
            if (! in_array($s['kind'], self::KINDS, true)) {
                $errors[] = ['code' => 'kind_invalid', 'message' => "Tipo de serviço inválido: {$s['kind']}."];

                continue;
            }
            $qm = self::milli($s['quantity']);
            $unit = (int) $s['unit_price_cents'];
            if ($qm <= 0 || $unit < 0) {
                $errors[] = ['code' => 'service_invalid', 'message' => "Quantidade ou preço inválido em: {$s['description']}."];

                continue;
            }
            $total = intdiv($qm * $unit + 999, 1000);
            $items[] = ['kind' => $s['kind'], 'description' => mb_substr($s['description'], 0, 200), 'quantity' => $qm / 1000, 'unit' => mb_substr($s['unit'], 0, 8),
                'unit_price_cents' => $unit, 'total_cents' => $total, 'position' => $pos++];
            $cost += $total;
        }
        $bp = fn (string $k, int $max) => max(0, min($max, (int) ($p[$k] ?? 0)));
        $overheadBp = $bp('overhead_bp', 10000);
        $marginBp = $bp('margin_bp', 30000);
        $taxBp = $bp('tax_bp', 3000);
        $discount = max(0, (int) ($p['discount_cents'] ?? 0));

        $overhead = self::pct($cost, $overheadBp);
        $margin = self::pct($cost + $overhead, $marginBp);
        $subtotal = $cost + $overhead + $margin;
        if ($discount > $subtotal) {
            $errors[] = ['code' => 'discount_too_big', 'message' => 'Desconto maior que o valor do orçamento.'];
            $discount = $subtotal;
        }
        $net = $subtotal - $discount;
        $total = $taxBp > 0 ? intdiv($net * 10000 + (10000 - $taxBp) - 1, 10000 - $taxBp) : $net;
        $tax = $total - $net;
        foreach ([['overhead', 'Custos indiretos', $overhead, $overheadBp], ['margin', 'Margem', $margin, $marginBp]] as [$k, $d, $v, $r]) {
            if ($v > 0) {
                $items[] = ['kind' => $k, 'description' => $d.' ('.self::pctLabel($r).')', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => $v, 'total_cents' => $v, 'position' => $pos++];
            }
        }
        if ($discount > 0) {
            $items[] = ['kind' => 'discount', 'description' => 'Desconto', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => $discount, 'total_cents' => -$discount, 'position' => $pos++];
        }
        if ($tax > 0) {
            $items[] = ['kind' => 'tax', 'description' => 'Impostos ('.self::pctLabel($taxBp).' sobre o preço)', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => $tax, 'total_cents' => $tax, 'position' => $pos++];
        }
        $cbp = max(0, (int) ($p['commission_bp'] ?? 0));
        $cmin = max(0, (int) ($p['commission_min_cents'] ?? 0));
        $commission = ($cbp > 0 || $cmin > 0) ? min($total, max($cmin, self::pct($total, $cbp))) : 0;

        return [
            'ok' => $errors === [] && $total > 0,
            'items' => $items,
            'totals' => ['cost_cents' => $cost, 'overhead_cents' => $overhead, 'margin_cents' => $margin, 'subtotal_cents' => $subtotal, 'discount_cents' => $discount,
                'tax_cents' => $tax, 'total_cents' => $total, 'commission_cents' => $commission, 'commission_bp' => $cbp, 'workshop_receives_cents' => $total - $commission],
            'errors' => $errors,
            'note' => 'O valor recebido ainda desconta a tarifa do Mercado Pago, que depende do meio de pagamento.',
        ];
    }

    private static function milli(float|int|string $q): int
    {
        return (int) round(((float) str_replace(',', '.', (string) $q)) * 1000);
    }

    private static function pct(int $v, int $bp): int
    {
        return $bp > 0 ? intdiv($v * $bp + 9999, 10000) : 0;
    }

    private static function pctLabel(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',').'%';
    }
}
