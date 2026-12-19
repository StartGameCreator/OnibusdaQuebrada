<?php

use App\Domains\Marcenaria\Engine\Barcode;
use App\Domains\Marcenaria\Engine\CashCount;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Installments;
use App\Domains\Marcenaria\Engine\PosPricing;

/** PDV e caixa (ADR-074) — contas feitas à mão, não copiadas da saída do motor. */
$throws = function (callable $fn, string $key): bool {
    try {
        $fn();
    } catch (EngineError $e) {
        return $e->key === $key;
    }

    return false;
};
$sheet = ['sheet_length_mm' => 2750, 'sheet_width_mm' => 1850];

return [
    'pdv_linha_e_quantidade' => function () use ($throws) {
        $f = [];
        PosPricing::milli('1,5') === 1500 || $f[] = '"1,5" = 1500 milésimos';
        PosPricing::milli(2) === 2000 || $f[] = '2 = 2000';
        $throws(fn () => PosPricing::milli('abc'), 'invalid_quantity') || $f[] = 'texto não é quantidade';
        // 1,5 × 19,99 = 29,985 → 29,99 (meio para cima); desconto 9,99 → 20,00
        PosPricing::line(1500, 1999, 999) === ['gross_cents' => 2999, 'discount_cents' => 999, 'total_cents' => 2000] || $f[] = '1,5 × 19,99 − 9,99';
        PosPricing::line(333, 100)['total_cents'] === 33 || $f[] = '0,333 × 1,00 = 0,33';
        $throws(fn () => PosPricing::line(1000, 500, 501), 'discount_too_high') || $f[] = 'desconto maior que o item';

        return $f;
    },
    'pdv_totais_desconto_e_troco' => function () use ($throws) {
        $f = [];
        $lines = [['gross_cents' => 2999, 'discount_cents' => 999, 'total_cents' => 2000], ['gross_cents' => 1000, 'discount_cents' => 0, 'total_cents' => 1000]];
        $t = PosPricing::totals($lines, 300, 50);
        // subtotal 30,00 − 3,00 + 0,50 = 27,50; desconto total 12,99 de 39,99 bruto = 32,48…% → 3249 bp (para cima)
        ($t['subtotal_cents'] === 3000 && $t['total_cents'] === 2750 && $t['discount_bp'] === 3249) || $f[] = 'totais: '.json_encode($t);
        $throws(fn () => PosPricing::totals($lines, 3001), 'discount_too_high') || $f[] = 'desconto geral maior que o subtotal';
        PosPricing::allocate(100, [2000, 1000]) === [67, 33] || $f[] = 'rateio 1,00 em 2:1 = 0,67 + 0,33';
        PosPricing::allocate(10, [1, 1, 1]) === [4, 3, 3] || $f[] = 'rateio 0,10 em 3 = 0,04 + 0,03 + 0,03';
        PosPricing::settle(2750, [['method' => 'cash', 'amount_cents' => 3000]]) === ['paid_cents' => 3000, 'change_cents' => 250, 'remaining_cents' => 0] || $f[] = 'troco de 30,00';
        PosPricing::settle(2750, [['method' => 'credit', 'amount_cents' => 2000], ['method' => 'cash', 'amount_cents' => 1000]])['change_cents'] === 250 || $f[] = 'misto com troco';
        $throws(fn () => PosPricing::settle(2750, [['method' => 'credit', 'amount_cents' => 3000]]), 'overpaid') || $f[] = 'cartão não dá troco';
        PosPricing::settle(2750, [['method' => 'pix', 'amount_cents' => 1000]])['remaining_cents'] === 1750 || $f[] = 'falta 17,50';

        return $f;
    },
    'pdv_peca_cortada_mdf_800x450' => function () use ($sheet) {
        $f = [];
        // MDF 2750 × 1850; peça 800 × 450; m² 45,00; fita numa borda longa a 2,50/m com 10% de perda; corte 3,00
        $r = PosPricing::cutPiece($sheet + ['length_mm' => 800, 'width_mm' => 450, 'quantity' => 1, 'price_m2_cents' => 4500, 'edges_long' => 1, 'edge_price_m_cents' => 250, 'edge_waste_pct' => 10, 'cut_price_cents' => 300]);
        $r['area_m2'] === 0.36 || $f[] = 'área 0,36 m²';
        $r['pieces_per_sheet'] === 12 || $f[] = '12 peças por chapa (3 × 4)';
        $r['cuts'] === 2 || $f[] = '2 cortes';
        $r['edge_mm_with_waste'] === 880 || $f[] = 'fita 800 mm + 10% = 880 mm';
        array_column($r['lines'], 'total_cents') === [1620, 600, 220] || $f[] = 'material 16,20 + cortes 6,00 + fita 2,20: '.json_encode(array_column($r['lines'], 'total_cents'));
        $r['total_cents'] === 2440 || $f[] = 'total 24,40';
        $r['sheet_fraction_milli'] === 71 || $f[] = '0,36 ÷ 5,0875 m² = 7,1% da chapa';

        return $f;
    },
    'pdv_peca_politicas_e_limites' => function () use ($sheet, $throws) {
        $f = [];
        // chapa inteira: 13 peças, 12 por chapa → 2 chapas × 289,90
        PosPricing::cutPiece($sheet + ['length_mm' => 800, 'width_mm' => 450, 'quantity' => 13, 'price_sheet_cents' => 28990, 'policy' => 'full_sheet'])['total_cents'] === 57980 || $f[] = '2 chapas';
        // proporcional pelo preço da chapa: 0,36 × 289,90 ÷ 5,0875 = 20,5138… → 20,52 (para cima)
        PosPricing::cutPiece($sheet + ['length_mm' => 800, 'width_mm' => 450, 'quantity' => 1, 'price_sheet_cents' => 28990])['total_cents'] === 2052 || $f[] = 'proporcional pela chapa';
        // 500 × 2700 só cabe girada: 3 por chapa, 2 cortes
        $g = PosPricing::cutPiece($sheet + ['length_mm' => 500, 'width_mm' => 2700, 'quantity' => 1, 'price_m2_cents' => 1000]);
        ($g['rotated'] && $g['pieces_per_sheet'] === 3 && $g['cuts'] === 2) || $f[] = 'peça girada';
        $throws(fn () => PosPricing::cutPiece($sheet + ['length_mm' => 500, 'width_mm' => 2700, 'grain' => true, 'price_m2_cents' => 1000]), 'piece_too_big') || $f[] = 'com veio não gira';
        $throws(fn () => PosPricing::cutPiece($sheet + ['length_mm' => 3000, 'width_mm' => 500, 'price_m2_cents' => 1000]), 'piece_too_big') || $f[] = 'maior que a chapa';
        PosPricing::cutPiece($sheet + ['length_mm' => 2750, 'width_mm' => 1850, 'price_m2_cents' => 1000])['cuts'] === 0 || $f[] = 'chapa do tamanho inteiro não leva corte';
        $throws(fn () => PosPricing::cutPiece($sheet + ['length_mm' => 800, 'width_mm' => 450, 'price_m2_cents' => 1000, 'edges_short' => 2]), 'no_price') || $f[] = 'fita sem preço';
        $throws(fn () => PosPricing::cutPiece(['length_mm' => 800, 'width_mm' => 450, 'price_m2_cents' => 1000]), 'no_sheet_size') || $f[] = 'sem tamanho de chapa';

        return $f;
    },
    'caixa_contagem_e_diferenca' => function () use ($throws) {
        $f = [];
        CashCount::total([5000 => 2, 1000 => 3, 25 => 4]) === 13100 || $f[] = '2×50 + 3×10 + 4×0,25 = 131,00';
        $throws(fn () => CashCount::total([300 => 1]), 'invalid_count') || $f[] = 'não existe nota de 3';
        $mov = [['method' => 'cash', 'amount_cents' => 10000], ['method' => 'cash', 'amount_cents' => 2750], ['method' => 'credit', 'amount_cents' => 5000],
            ['method' => 'cash', 'amount_cents' => -250], ['method' => 'cash', 'amount_cents' => -3000]];
        CashCount::expected($mov) === 9500 || $f[] = '100 + 27,50 − 2,50 − 30 = 95,00 em dinheiro';
        CashCount::close(9500, 9400) === ['expected_cents' => 9500, 'counted_cents' => 9400, 'difference_cents' => -100, 'status' => 'short'] || $f[] = 'falta 1,00';
        CashCount::close(9500, 9500)['status'] === 'ok' || $f[] = 'confere';
        CashCount::byMethod($mov) === ['cash' => 9500, 'credit' => 5000] || $f[] = 'por forma';

        return $f;
    },
    'pdv_codigo_de_barras_e_balanca' => function () use ($throws) {
        $f = [];
        Barcode::valid('4006381333931') || $f[] = 'EAN-13 válido';
        Barcode::valid('96385074') || $f[] = 'EAN-8 válido';
        ! Barcode::valid('4006381333932') || $f[] = 'verificador errado';
        // 2 | 01234 | 0 | 01250 | 4 — 1,250 kg do produto 01234
        Barcode::scaleLabel('2012340012504', ['plu_digits' => 5]) === ['plu' => '01234', 'weight_g' => 1250] || $f[] = 'etiqueta de peso';
        Barcode::scaleLabel('2012340012504', ['plu_digits' => 5, 'mode' => 'price']) === ['plu' => '01234', 'price_cents' => 1250] || $f[] = 'etiqueta de preço';
        Barcode::scaleLabel('2012340012505', ['plu_digits' => 5]) === null || $f[] = 'etiqueta com verificador errado';
        Barcode::scaleLabel('4006381333931', ['plu_digits' => 5]) === null || $f[] = 'EAN comum não é etiqueta';
        $throws(fn () => Barcode::scaleLabel('2012340012504', ['plu_digits' => 7]), 'invalid_scale_config') || $f[] = 'config inválida';

        return $f;
    },
    'pagamento_parcelas_e_etapas' => function () use ($throws) {
        $f = [];
        Installments::split(10000, 3) === [3334, 3333, 3333] || $f[] = '100,00 em 3';
        Installments::split(100, 7) === [15, 15, 14, 14, 14, 14, 14] || $f[] = '1,00 em 7';
        Installments::addMonths('2026-01-31', 1) === '2026-02-28' || $f[] = '31/01 + 1 mês';
        Installments::addMonths('2028-01-31', 1) === '2028-02-29' || $f[] = 'ano bissexto';
        Installments::addMonths('2026-12-15', 2) === '2027-02-15' || $f[] = 'virada de ano';
        array_column(Installments::monthly(10000, 3, '2026-01-31'), 'due_on') === ['2026-01-31', '2026-02-28', '2026-03-31'] || $f[] = 'vencimentos';
        // exemplo do prompt: 8.000 = entrada 3.000 + fabricação 2.000 + saldo na entrega
        array_column(Installments::stages(800000, [['label' => 'Entrada', 'amount_cents' => 300000], ['label' => 'Fabricação', 'amount_cents' => 200000], ['label' => 'Entrega', 'rest' => true]]), 'amount_cents') === [300000, 200000, 300000] || $f[] = 'etapas do projeto';
        $throws(fn () => Installments::stages(800000, [['label' => 'A', 'amount_cents' => 300000], ['label' => 'B', 'amount_cents' => 200000]]), 'schedule_mismatch') || $f[] = 'soma não fecha';
        $throws(fn () => Installments::split(100, 0), 'invalid_installments') || $f[] = 'zero parcelas';

        return $f;
    },
];
