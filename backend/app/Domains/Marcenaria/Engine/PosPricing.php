<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Preço de balcão do PDV (ADR-074). PHP puro, dinheiro em centavos, medidas em mm, quantidades em milésimos.
 * O preço vem SEMPRE do cadastro da marcenaria (produto, tabela de preço, serviço) — aqui só se faz conta.
 * Arredondamento: quantidade × preço meio-para-cima; área e fita de material para cima (mesma regra do Bom).
 */
final class PosPricing
{
    /** Quantidade em milésimos (3 casas), aceita "1,5", "1.5", 2. */
    public static function milli(int|float|string $q): int
    {
        $s = is_string($q) ? str_replace(',', '.', trim($q)) : (string) $q;
        if (! is_numeric($s)) {
            throw new EngineError('invalid_quantity', 'Quantidade inválida.');
        }

        return (int) round(((float) $s) * 1000);
    }

    /** Total de uma linha: quantidade × preço (meio para cima) − desconto da linha. */
    public static function line(int $qtyMilli, int $unitCents, int $discountCents = 0): array
    {
        if ($qtyMilli <= 0 || $unitCents < 0 || $discountCents < 0) {
            throw new EngineError('invalid_line', 'Quantidade, preço ou desconto inválido.');
        }
        $gross = intdiv($qtyMilli * $unitCents + 500, 1000);
        if ($discountCents > $gross) {
            throw new EngineError('discount_too_high', 'O desconto não pode passar do valor do item.');
        }

        return ['gross_cents' => $gross, 'discount_cents' => $discountCents, 'total_cents' => $gross - $discountCents];
    }

    /**
     * Totais da venda. $lines = [['gross_cents','discount_cents','total_cents'], ...].
     * Desconto geral sobre o subtotal (já líquido dos descontos de item); acréscimo somado no fim.
     * discount_bp = desconto total (itens + geral) sobre o bruto, em pontos-base, arredondado para CIMA (para o limite nunca ser burlado por centavos).
     */
    public static function totals(array $lines, int $generalDiscountCents = 0, int $surchargeCents = 0): array
    {
        if ($generalDiscountCents < 0 || $surchargeCents < 0) {
            throw new EngineError('invalid_adjustment', 'Desconto ou acréscimo inválido.');
        }
        $gross = array_sum(array_column($lines, 'gross_cents'));
        $itemDiscount = array_sum(array_column($lines, 'discount_cents'));
        $subtotal = array_sum(array_column($lines, 'total_cents'));
        if ($generalDiscountCents > $subtotal) {
            throw new EngineError('discount_too_high', 'O desconto não pode passar do valor da venda.');
        }
        $discount = $itemDiscount + $generalDiscountCents;
        $bp = $gross > 0 ? intdiv($discount * 10000 + $gross - 1, $gross) : 0;

        return ['gross_cents' => $gross, 'item_discount_cents' => $itemDiscount, 'subtotal_cents' => $subtotal, 'discount_cents' => $generalDiscountCents,
            'surcharge_cents' => $surchargeCents, 'total_cents' => $subtotal - $generalDiscountCents + $surchargeCents, 'discount_bp' => $bp];
    }

    /** Reparte um valor (desconto geral) entre as linhas, proporcional ao total de cada uma; centavos que sobram vão para os maiores restos. */
    public static function allocate(int $amount, array $lineTotals): array
    {
        $sum = array_sum($lineTotals);
        if ($sum <= 0 || $amount <= 0) {
            return array_fill(0, count($lineTotals), 0);
        }
        $out = [];
        $rest = [];
        foreach ($lineTotals as $i => $t) {
            $out[$i] = intdiv($amount * $t, $sum);
            $rest[$i] = ($amount * $t) % $sum;
        }
        $left = $amount - array_sum($out);
        arsort($rest);
        foreach (array_keys($rest) as $i) {
            if ($left-- <= 0) {
                break;
            }
            $out[$i]++;
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Pagamentos x total. Só dinheiro pode passar do total (gera troco), e só até o valor pago em dinheiro.
     * $payments = [['method' => 'cash'|..., 'amount_cents' => int], ...]
     */
    public static function settle(int $totalCents, array $payments): array
    {
        $paid = 0;
        $cash = 0;
        foreach ($payments as $p) {
            $a = (int) $p['amount_cents'];
            if ($a <= 0) {
                throw new EngineError('invalid_payment', 'Valor de pagamento inválido.');
            }
            $paid += $a;
            if ($p['method'] === 'cash') {
                $cash += $a;
            }
        }
        $over = $paid - $totalCents;
        if ($over > 0 && $over > $cash) {
            throw new EngineError('overpaid', 'Só pagamento em dinheiro pode passar do total (troco).');
        }

        return ['paid_cents' => $paid, 'change_cents' => max(0, $over), 'remaining_cents' => max(0, -$over)];
    }

    /**
     * Peça cortada no balcão (seção 8 do prompt). Ex.: MDF 800 × 450 × 18.
     * $p = [length_mm, width_mm, quantity, sheet_length_mm, sheet_width_mm, price_sheet_cents?|price_m2_cents?,
     *       policy: proportional|full_sheet, edges_long (0–2), edges_short (0–2), edge_price_m_cents, edge_waste_pct,
     *       cut_price_cents, services: [[description, quantity (milli), unit_price_cents]]]
     * Cortes: por peça, um corte para cada medida diferente da chapa (peça do tamanho da chapa não leva corte).
     * Chapa inteira: peças por chapa pelo encaixe em grade (com giro de 90° quando o material não tem veio).
     */
    public static function cutPiece(array $p): array
    {
        $L = (int) ($p['length_mm'] ?? 0);
        $W = (int) ($p['width_mm'] ?? 0);
        $q = (int) ($p['quantity'] ?? 1);
        $SL = (int) ($p['sheet_length_mm'] ?? 0);
        $SW = (int) ($p['sheet_width_mm'] ?? 0);
        if ($L <= 0 || $W <= 0 || $q <= 0 || $q > 10000) {
            throw new EngineError('invalid_piece', 'Informe comprimento, largura e quantidade da peça.');
        }
        if ($SL <= 0 || $SW <= 0) {
            throw new EngineError('no_sheet_size', 'O material precisa ter o tamanho da chapa cadastrado.');
        }
        $grain = (bool) ($p['grain'] ?? false);
        $straight = $L <= $SL && $W <= $SW;
        $turned = ! $grain && $L <= $SW && $W <= $SL;
        if (! $straight && ! $turned) {
            throw new EngineError('piece_too_big', 'A peça é maior que a chapa.');
        }
        $perSheet = max($straight ? intdiv($SL, $L) * intdiv($SW, $W) : 0, $turned ? intdiv($SW, $L) * intdiv($SL, $W) : 0);
        [$a, $b] = $straight ? [$SL, $SW] : [$SW, $SL];
        $cutsEach = ($L < $a ? 1 : 0) + ($W < $b ? 1 : 0);
        $areaEach = $L * $W;
        $areaTotal = $areaEach * $q;
        $sheetArea = $SL * $SW;
        $policy = $p['policy'] ?? 'proportional';
        $sheets = intdiv($q + $perSheet - 1, $perSheet);
        $ps = $p['price_sheet_cents'] ?? null;
        $pm2 = $p['price_m2_cents'] ?? null;
        if ($policy === 'full_sheet') {
            if ($ps === null) {
                throw new EngineError('no_price', 'Cadastre o preço da chapa inteira.');
            }
            $material = $sheets * (int) $ps;
        } elseif ($pm2 !== null) {
            $material = intdiv($areaTotal * (int) $pm2 + 999_999, 1_000_000);
        } elseif ($ps !== null) {
            $material = intdiv($areaTotal * (int) $ps + $sheetArea - 1, $sheetArea);
        } else {
            throw new EngineError('no_price', 'Cadastre o preço do material (chapa ou m²).');
        }
        $lines = [['kind' => 'material', 'description' => 'Material', 'quantity_milli' => $policy === 'full_sheet' ? $sheets * 1000 : intdiv($areaTotal + 500, 1000),
            'unit' => $policy === 'full_sheet' ? 'chapa' : 'm2', 'total_cents' => $material]];
        $cuts = $cutsEach * $q;
        $cutPrice = (int) ($p['cut_price_cents'] ?? 0);
        if ($cuts > 0 && $cutPrice > 0) {
            $lines[] = ['kind' => 'cutting', 'description' => 'Cortes', 'quantity_milli' => $cuts * 1000, 'unit' => 'corte', 'total_cents' => $cuts * $cutPrice];
        }
        $el = min(2, max(0, (int) ($p['edges_long'] ?? 0)));
        $es = min(2, max(0, (int) ($p['edges_short'] ?? 0)));
        $edgeMm = ($el * $L + $es * $W) * $q;
        $edgeWithWaste = intdiv($edgeMm * (100 + max(0, (int) ($p['edge_waste_pct'] ?? 0))) + 99, 100);
        $edgePrice = $p['edge_price_m_cents'] ?? null;
        if ($edgeMm > 0) {
            if ($edgePrice === null) {
                throw new EngineError('no_price', 'Cadastre o preço do metro de fita de borda.');
            }
            $lines[] = ['kind' => 'edging', 'description' => 'Fita de borda', 'quantity_milli' => $edgeWithWaste, 'unit' => 'm', 'total_cents' => intdiv($edgeWithWaste * (int) $edgePrice + 999, 1000)];
        }
        foreach ($p['services'] ?? [] as $s) {
            $ln = self::line((int) $s['quantity_milli'], (int) $s['unit_price_cents']);
            $lines[] = ['kind' => 'service', 'description' => (string) $s['description'], 'quantity_milli' => (int) $s['quantity_milli'], 'unit' => (string) ($s['unit'] ?? 'un'), 'total_cents' => $ln['total_cents']];
        }

        return ['area_mm2' => $areaTotal, 'area_m2' => round($areaTotal / 1_000_000, 3), 'pieces_per_sheet' => $perSheet, 'sheets' => $sheets, 'cuts' => $cuts,
            'edge_mm' => $edgeMm, 'edge_mm_with_waste' => $edgeWithWaste, 'rotated' => ! $straight, 'lines' => $lines, 'total_cents' => array_sum(array_column($lines, 'total_cents')),
            'sheet_fraction_milli' => intdiv($areaTotal * 1000 + $sheetArea - 1, $sheetArea)];
    }
}
