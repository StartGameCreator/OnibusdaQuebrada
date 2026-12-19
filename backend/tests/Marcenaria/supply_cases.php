<?php

use App\Domains\Marcenaria\Engine\DigitalSale;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Engine\RfqComparator;

/**
 * Cotação de fornecedores (contas feitas à mão).
 * Itens: A = 3 chapas ; B = 12,5 m de fita ; C = 8 dobradiças.
 *   R1 (5 dias): A 250,00 → 750,00 ; B 1,80/m → 22,50 ; C 4,50 → 36,00 ; total 808,50 (completo)
 *   R2 (2 dias): A indisponível ; B 1,50/m → 18,75 ; C 4,00 → 32,00 ; total 50,75 (2 de 3)
 *   R3 (3 dias): A 240,00 → 720,00 ; B 2,00/m → 25,00 ; C 5,00 → 40,00 ; total 785,00 (completo)
 * Mais barato completo = R3 (78500). Mais rápido completo = R3 (3 dias < 5).
 * Melhor por item: A R3 72000, B R2 1875, C R2 3200 → dividido 77075 ; economia 78500 − 77075 = 1425.
 */
return [
    'cotacao_comparacao_contas_a_mao' => function () {
        $items = [['key' => 'A', 'name' => 'MDF 18', 'quantity' => 3, 'unit' => 'chapa'], ['key' => 'B', 'name' => 'Fita 22', 'quantity' => 12.5, 'unit' => 'm'],
            ['key' => 'C', 'name' => 'Dobradiça', 'quantity' => 8, 'unit' => 'un']];
        $r = fn ($id, $days, $a, $b, $c) => ['id' => $id, 'supplier' => "F{$id}", 'delivery_days' => $days, 'items' => [
            'A' => ['unit_price_cents' => $a, 'available' => $a !== null], 'B' => ['unit_price_cents' => $b, 'available' => true], 'C' => ['unit_price_cents' => $c, 'available' => true]]];
        $s = (new RfqComparator)->compare($items, [$r(1, 5, 25000, 180, 450), $r(2, 2, null, 150, 400), $r(3, 3, 24000, 200, 500)]);
        $f = [];
        $tot = array_column($s['responses'], 'total_cents', 'id');
        $tot === [1 => 80850, 2 => 5075, 3 => 78500] || $f[] = 'totais '.json_encode($tot);
        $s['responses'][1]['complete'] === false && $s['responses'][1]['covered'] === 2 || $f[] = 'R2 cobertura';
        $s['cheapest_complete'] === ['response_id' => 3, 'total_cents' => 78500] || $f[] = 'mais barato '.json_encode($s['cheapest_complete']);
        $s['fastest_complete'] === ['response_id' => 3, 'delivery_days' => 3] || $f[] = 'mais rápido '.json_encode($s['fastest_complete']);
        $s['best_by_item'] === ['A' => ['response_id' => 3, 'cents' => 72000], 'B' => ['response_id' => 2, 'cents' => 1875], 'C' => ['response_id' => 2, 'cents' => 3200]] || $f[] = 'por item '.json_encode($s['best_by_item']);
        $s['split'] === ['total_cents' => 77075, 'complete' => true, 'missing' => [], 'savings_vs_single_cents' => 1425] || $f[] = 'dividido '.json_encode($s['split']);

        return $f;
    },
    'cotacao_arredondamento_e_empate' => function () {
        $f = [];
        RfqComparator::line(333, 1.5) === 500 || $f[] = 'linha 333×1,5 '.RfqComparator::line(333, 1.5);   // 499,5 → 500
        RfqComparator::line(100, 0.001) === 1 || $f[] = 'linha mínima';                                       // 0,1 → 1
        $items = [['key' => 'X', 'name' => 'x', 'quantity' => 1, 'unit' => 'un']];
        $one = fn ($id, $days) => ['id' => $id, 'supplier' => "F{$id}", 'delivery_days' => $days, 'items' => ['X' => ['unit_price_cents' => 100, 'available' => true]]];
        (new RfqComparator)->compare($items, [$one(5, 4), $one(4, 4)])['best_by_item']['X']['response_id'] === 4 || $f[] = 'empate pelo id';
        (new RfqComparator)->compare($items, [$one(5, 4), $one(4, 4), $one(6, 2)])['best_by_item']['X']['response_id'] === 6 || $f[] = 'empate pelo prazo';
        $none = (new RfqComparator)->compare($items, [['id' => 1, 'supplier' => 'F', 'delivery_days' => 1, 'items' => ['X' => ['unit_price_cents' => 100, 'available' => false]]]]);
        $none['cheapest_complete'] === null && $none['split']['missing'] === ['X'] && $none['split']['savings_vs_single_cents'] === null || $f[] = 'indisponível';

        return $f;
    },
    'cotacao_itens_da_lista_de_materiais' => function () {
        $lines = [['type' => 'sheet', 'name' => 'MDF 18', 'material_id' => 12, 'quantity' => 3, 'unit' => 'chapa', 'total_cents' => 75000],
            ['type' => 'edge', 'name' => 'Fita 22', 'quantity' => 12.5, 'unit' => 'm', 'total_cents' => 2250],
            ['type' => 'hardware', 'key' => 'dobradica_35', 'name' => 'Dobradiça', 'quantity' => 8, 'unit' => 'un', 'total_cents' => null],
            ['type' => 'service', 'name' => 'Montagem', 'quantity' => 1, 'unit' => 'un'], ['type' => 'sheet', 'name' => 'Zero', 'material_id' => 9, 'quantity' => 0, 'unit' => 'chapa']];
        $it = RfqComparator::itemsFromBom($lines);
        $f = [];
        count($it) === 3 || $f[] = 'itens '.count($it);
        ($it[0]['key'] ?? '') === 'sheet:12' && ($it[2]['key'] ?? '') === 'hw:dobradica_35' && ($it[2]['engine_key'] ?? '') === 'dobradica_35' || $f[] = 'chaves';
        foreach ($it as $i) {
            array_key_exists('total_cents', $i) && $f[] = 'preço da marcenaria vazou para o fornecedor';
        }

        return $f;
    },
    'projeto_digital_preco_e_fluxo' => function () {
        $f = [];
        DigitalSale::price(15000, 1000, 500)['commission_cents'] === 1500 || $f[] = '10% de 150';
        DigitalSale::price(15000, 1000, 500)['seller_receives_cents'] === 13500 || $f[] = 'recebe 135';
        DigitalSale::price(3000, 1000, 500)['commission_cents'] === 500 || $f[] = 'mínimo';
        DigitalSale::price(333, 250, 0)['commission_cents'] === 9 || $f[] = '2,5% de 3,33 arredonda para cima';   // 8,325 → 9
        DigitalSale::price(400, 0, 500)['commission_cents'] === 400 || $f[] = 'mínimo limitado ao preço';
        DigitalSale::price(400, null, null)['commission_cents'] === 0 || $f[] = 'sem regra = sem comissão';
        try {
            DigitalSale::price(0, 1000, 0);
            $f[] = 'preço zero aceito';
        } catch (EngineError) {
        }
        OrderFlow::can('paid', 'completed', 'digital') || $f[] = 'digital pago → concluído';
        OrderFlow::can('paid', 'in_production', 'digital') && $f[] = 'digital não vai para produção';
        OrderFlow::can('paid', 'in_production') || $f[] = 'móvel pago → produção';
        OrderFlow::can('paid', 'completed') && $f[] = 'móvel não pula a produção';
        OrderFlow::manualNext('paid', 'digital') === [] || $f[] = 'digital sem mudança manual depois de pago';
        OrderFlow::manualNext('awaiting_payment', 'digital') === ['cancelled'] || $f[] = 'digital cancelar';
        OrderFlow::manualNext('in_production') === ['finishing', 'ready'] || $f[] = 'manual móvel';

        return $f;
    },
];
