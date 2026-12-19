<?php

use App\Domains\Marcenaria\Engine\OrderFlow;
use App\Domains\Marcenaria\Engine\QuoteCalculator;
use App\Domains\Marcenaria\Payments\MpSignature;

/**
 * Orçamento, fluxo do pedido e assinatura do webhook (ADR-066). Contas à mão:
 *   materiais 30000 + 10175 + 494 + 1800 = 42469; mão de obra 8 h × 5000 = 40000; frete 15000 → custo 97469
 *   indiretos 10%: ⌈9746,9⌉ = 9747 → 107216; margem 20%: ⌈21443,2⌉ = 21444 → subtotal 128660; desconto 660 → 128000
 *   imposto por dentro 6%: ⌈128000 ÷ 0,94⌉ = ⌈136170,21⌉ = 136171 → imposto 8171
 *   comissão 5% (mín. 1000): ⌈6808,55⌉ = 6809 → marcenaria recebe 129362 (antes da tarifa do Mercado Pago)
 */
$materials = [
    ['kind' => 'sheet', 'description' => 'MDF 18', 'quantity' => 1, 'unit' => 'chapa', 'total_cents' => 30000],
    ['kind' => 'sheet', 'description' => 'HDF 6', 'quantity' => 1, 'unit' => 'chapa', 'total_cents' => 10175],
    ['kind' => 'edge', 'description' => 'Fita 0,45', 'quantity' => 4.11, 'unit' => 'm', 'total_cents' => 494],
    ['kind' => 'hardware', 'description' => 'Dobradiça', 'quantity' => 4, 'unit' => 'un', 'total_cents' => 1800],
];
$services = [
    ['kind' => 'labor', 'description' => 'Fabricação', 'quantity' => 8, 'unit' => 'h', 'unit_price_cents' => 5000],
    ['kind' => 'transport', 'description' => 'Frete', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 15000],
];

return [
    'orcamento_contas_a_mao' => function () use ($materials, $services) {
        $q = (new QuoteCalculator)->calculate($materials, $services, ['overhead_bp' => 1000, 'margin_bp' => 2000, 'discount_cents' => 660, 'tax_bp' => 600, 'commission_bp' => 500, 'commission_min_cents' => 1000]);
        $t = $q['totals'];
        $want = ['cost_cents' => 97469, 'overhead_cents' => 9747, 'margin_cents' => 21444, 'subtotal_cents' => 128660, 'discount_cents' => 660, 'tax_cents' => 8171,
            'total_cents' => 136171, 'commission_cents' => 6809, 'workshop_receives_cents' => 129362];
        $f = [];
        foreach ($want as $k => $v) {
            $t[$k] === $v || $f[] = "{$k}: esperava {$v}, veio {$t[$k]}";
        }
        $q['ok'] || $f[] = 'deveria estar ok';
        array_sum(array_column($q['items'], 'total_cents')) === $t['total_cents'] || $f[] = 'soma das linhas ≠ total';

        return $f;
    },
    'orcamento_quantidade_fracionada_e_minimo' => function () {
        // 1,5 h × R$ 50,00 = 7500; comissão 5% = 375 < mínimo 1000 → 1000
        $q = (new QuoteCalculator)->calculate([], [['kind' => 'labor', 'description' => 'Ajuste', 'quantity' => '1,5', 'unit' => 'h', 'unit_price_cents' => 5000]], ['commission_bp' => 500, 'commission_min_cents' => 1000]);
        $f = [];
        $q['totals']['total_cents'] === 7500 || $f[] = 'total '.$q['totals']['total_cents'];
        $q['totals']['commission_cents'] === 1000 || $f[] = 'comissão mínima '.$q['totals']['commission_cents'];

        return $f;
    },
    'orcamento_sem_preco_bloqueia' => function () {
        $q = (new QuoteCalculator)->calculate([['kind' => 'hardware', 'description' => 'Puxador', 'quantity' => 2, 'unit' => 'un', 'total_cents' => null]], []);

        return ! $q['ok'] && $q['errors'][0]['code'] === 'missing_price' ? [] : ['deveria recusar item sem preço'];
    },
    'orcamento_sem_comissao_configurada' => function () {
        $q = (new QuoteCalculator)->calculate([], [['kind' => 'design', 'description' => 'Projeto', 'quantity' => 1, 'unit' => 'un', 'unit_price_cents' => 20000]]);

        return $q['totals']['commission_cents'] === 0 && $q['totals']['workshop_receives_cents'] === 20000 ? [] : ['sem regra no banco, comissão precisa ser zero'];
    },
    'pedido_transicoes' => function () {
        $f = [];
        OrderFlow::can('awaiting_payment', 'paid') || $f[] = 'pagar';
        OrderFlow::can('awaiting_payment', 'in_production') && $f[] = 'produzir sem pagar';
        OrderFlow::can('paid', 'cancelled') && $f[] = 'cancelar pago sem estorno';
        OrderFlow::can('completed', 'in_production') && $f[] = 'voltar de concluído';
        OrderFlow::can('ready', 'completed') || $f[] = 'retirada no local';

        return $f;
    },
    'webhook_assinatura' => function () {
        $secret = 'segredo-de-teste';
        $ts = '1704908010';
        $manifest = 'id:123456;request-id:bb56a2f1-6aae-46ac-982e-9dcd3581d08e;ts:1704908010;';
        $sig = hash_hmac('sha256', $manifest, $secret);
        $f = [];
        MpSignature::manifest('123456', 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', $ts) === $manifest || $f[] = 'manifesto fora do modelo da documentação';
        MpSignature::verify("ts={$ts},v1={$sig}", 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', '123456', $secret) || $f[] = 'assinatura válida recusada';
        MpSignature::verify("ts={$ts},v1={$sig}", 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', '123457', $secret) && $f[] = 'aceitou id trocado';
        MpSignature::verify("ts=1704908011,v1={$sig}", 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', '123456', $secret) && $f[] = 'aceitou ts trocado';
        MpSignature::verify("ts={$ts},v1={$sig}", 'bb56a2f1-6aae-46ac-982e-9dcd3581d08e', '123456', 'outro') && $f[] = 'aceitou segredo errado';
        MpSignature::verify(null, 'x', '1', $secret) && $f[] = 'aceitou sem header';
        MpSignature::manifest('ORD01ABC', 'r', '1') === 'id:ord01abc;request-id:r;ts:1;' || $f[] = 'id alfanumérico em minúsculas';
        MpSignature::manifest(null, 'r', '1') === 'request-id:r;ts:1;' || $f[] = 'parte ausente sai do manifesto';

        return $f;
    },
];
