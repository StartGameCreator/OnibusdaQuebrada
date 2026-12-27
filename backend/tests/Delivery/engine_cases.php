<?php

use App\Domains\Delivery\Engine\Commission;
use App\Domains\Delivery\Engine\Discounts;
use App\Domains\Delivery\Engine\DlError;
use App\Domains\Delivery\Engine\Freight;
use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Engine\Pricing;
use App\Domains\Delivery\Engine\Rating;

/** Delivery Food da Quebrada (ADR-107) — contas feitas à mão. Dinheiro em centavos, distância em metros. */
$eq = fn ($got, $want) => $got === $want ? [] : ['veio '.json_encode($got, JSON_UNESCAPED_UNICODE).', esperado '.json_encode($want, JSON_UNESCAPED_UNICODE)];
$err = function (callable $fn): ?string {
    try {
        $fn();
    } catch (DlError $e) {
        return $e->key;
    }

    return null;
};
$opt = fn (int $id, int $price, int $max = 1) => ['id' => $id, 'name' => "O{$id}", 'price' => $price, 'max_qty' => $max];
$group = fn (array $x) => $x + ['id' => 1, 'name' => 'G', 'min' => 0, 'max' => 1, 'pricing' => 'sum', 'options' => []];
// Pizza de R$ 30,00: tamanho obrigatório (+R$ 12,00 na grande), até 2 sabores cobrando o mais caro, borda opcional de R$ 8,00
$pizza = fn (string $rule = 'max') => ['price' => 3000, 'groups' => [$group(['name' => 'Tamanho', 'min' => 1, 'options' => [$opt(1, 0), $opt(2, 1200)]]), $group(['name' => 'Sabores', 'min' => 1, 'max' => 2, 'pricing' => $rule, 'options' => [$opt(3, 500), $opt(4, 1100)]]), $group(['name' => 'Borda', 'options' => [$opt(5, 800)]])]];
$rule = fn (array $x = []) => Freight::normalize($x + ['mode' => 'distance', 'radius_km' => 8, 'base_cents' => 400, 'included_km' => 2, 'per_km_cents' => 150, 'min_cents' => 500]);
$promo = fn (array $x) => $x + ['id' => 1, 'name' => 'Promo', 'kind' => 'percent', 'value' => 1000, 'min' => 0, 'product_ids' => null];
$coupon = fn (array $x) => $x + ['id' => 9, 'code' => 'CUPOM', 'kind' => 'percent', 'value' => 2000, 'max' => null, 'min' => 0, 'stackable' => false, 'platform_share_bp' => 0];
$items = [['product_id' => 1, 'total' => 6000], ['product_id' => 2, 'total' => 4000]];
$short = fn (array $r) => [$r['store'], $r['platform'], $r['points'], array_column($r['lines'], 'type')];
$delivery = ['kind' => 'delivery', 'paid_online' => true];
$pickup = ['kind' => 'pickup', 'paid_online' => false];

return [
    // 30,00 + 12,00 (grande) + 11,00 (sabor mais caro) + 8,00 (borda) = 61,00
    'delivery_pizza_cobra_sabor_mais_caro' => fn () => $eq(Pricing::unit($pizza(), [2 => 1, 3 => 1, 4 => 1, 5 => 1])['unit'], 6100),
    // média de 5,00 e 11,00 = 8,00 → 30 + 12 + 8 = 50,00
    'delivery_pizza_media_dos_sabores' => fn () => $eq(Pricing::unit($pizza('average'), [2 => 1, 3 => 1, 4 => 1])['unit'], 5000),
    'delivery_adicional_repetido_soma' => fn () => $eq(Pricing::unit(['price' => 2000, 'groups' => [$group(['max' => 3, 'options' => [$opt(1, 350, 3)]])]], [1 => 3])['unit'], 3050),
    // Vitrine da pizza sem preço base: 1 sabor obrigatório, o mais barato custa 45,00 → "a partir de 45,00"
    'delivery_preco_a_partir_de' => fn () => $eq(Pricing::from([['min' => 1, 'pricing' => 'max', 'options' => [['price_cents' => 5200, 'max_qty' => 1], ['price_cents' => 4500, 'max_qty' => 1]]], ['min' => 0, 'pricing' => 'sum', 'options' => [['price_cents' => 800, 'max_qty' => 1]]]]), ['extra' => 4500, 'varies' => true]),
    // 3 obrigatórios somando: o de 2,00 aceita 2 vezes e o de 3,00 completa = 7,00
    'delivery_preco_minimo_repetido' => fn () => $eq(Pricing::from([['min' => 3, 'pricing' => 'sum', 'options' => [['price_cents' => 300, 'max_qty' => 1], ['price_cents' => 200, 'max_qty' => 2]]]]), ['extra' => 700, 'varies' => true]),
    'delivery_opcao_obrigatoria' => fn () => $eq($err(fn () => Pricing::unit($pizza(), [3 => 1])), 'option_required'),
    'delivery_limite_do_grupo' => fn () => $eq($err(fn () => Pricing::unit(['price' => 100, 'groups' => [$group(['max' => 2, 'options' => [$opt(1, 0, 5)]])]], [1 => 3])), 'option_limit'),
    'delivery_opcao_de_outro_produto' => fn () => $eq($err(fn () => Pricing::unit($pizza(), [1 => 1, 3 => 1, 99 => 1])), 'option_gone'),

    // 1.000 m em linha reta × 1,3 = 1.300 m; 1.010 × 1,3 = 1.313 → sobe para 1.400
    'delivery_distancia_estimada' => fn () => $eq([Freight::road(1000), Freight::road(1010)], [1300, 1400]),
    // 5,0 km: 4,00 + 3 km além dos 2 incluídos × 1,50 = 8,50
    'delivery_frete_por_distancia' => fn () => $eq(Freight::fee($rule(), 5000, null, 3000, '12:00'), 850),
    // 1 km: 4,00 fica abaixo do mínimo de 5,00
    'delivery_frete_minimo' => fn () => $eq(Freight::fee($rule(), 1000, null, 3000, '12:00'), 500),
    // Adicional de R$ 3,00 das 22h às 2h vale 1h da manhã e não vale às 2h
    'delivery_adicional_da_madrugada' => fn () => $eq([Freight::fee($rule(['extra' => ['from' => '22:00', 'to' => '02:00', 'cents' => 300]]), 5000, null, 0, '01:00'), Freight::fee($rule(['extra' => ['from' => '22:00', 'to' => '02:00', 'cents' => 300]]), 5000, null, 0, '02:00')], [1150, 850]),
    'delivery_frete_gratis_acima_de' => fn () => $eq([Freight::fee($rule(['free_over_cents' => 8000]), 5000, null, 8000, '12:00'), Freight::fee($rule(['free_over_cents' => 8000]), 5000, null, 7999, '12:00')], [0, 850]),
    'delivery_fora_do_raio' => fn () => $eq([$err(fn () => Freight::fee($rule(), 8100, null, 0, '12:00')), $err(fn () => Freight::fee($rule(), 5000, null, 0, '12:00', ['max_radius_km' => 4]))], ['out_of_area', 'out_of_area']),
    'delivery_bairro' => fn () => $eq([Freight::fee($rule(['mode' => 'zones']), 3000, ['fee_cents' => 700, 'blocked' => false], 0, '12:00'), $err(fn () => Freight::fee($rule(['mode' => 'zones']), 3000, null, 0, '12:00')), $err(fn () => Freight::fee($rule(), 3000, ['fee_cents' => 0, 'blocked' => true], 0, '12:00'))], [700, 'out_of_area', 'zone_blocked']),
    // Teto da cidade de R$ 8,00 segura os R$ 8,50; entrega grátis não sobe para o mínimo da cidade
    'delivery_limites_da_cidade' => fn () => $eq([Freight::fee($rule(), 5000, null, 0, '12:00', ['max_cents' => 800]), Freight::fee($rule(['mode' => 'fixed', 'base_cents' => 0]), 1000, null, 0, '12:00', ['min_cents' => 300])], [800, 0]),
    // 5 km: 3,00 + 5 × 1,20 = 9,00; 1 km: 4,20 sobe para o mínimo de 6,00; sem regra não há valor
    'delivery_ganho_do_entregador' => fn () => $eq([Freight::courierPay(['base_cents' => 300, 'per_km_cents' => 120, 'min_cents' => 600], 5000), Freight::courierPay(['base_cents' => 300, 'per_km_cents' => 120, 'min_cents' => 600], 1000), Freight::courierPay(null, 1000)], [900, 600, null]),
    // 4,4 km a 22 km/h = 12 min + 5
    'delivery_minutos_do_trajeto' => fn () => $eq(Freight::minutes(4400), 17),

    // R$ 100,00 em produtos, cupom de 20% com teto de R$ 15,00, metade paga pela plataforma
    'delivery_cupom_com_teto_dividido' => fn () => $eq($short(Discounts::apply($items, 800, [], $coupon(['max' => 1500, 'platform_share_bp' => 5000]), null)), [750, 750, 0, ['coupon']]),
    // Promoção de 10% só no produto 2 (R$ 40,00) = 4,00
    'delivery_promocao_so_no_produto' => fn () => $eq($short(Discounts::apply($items, 800, [$promo(['product_ids' => [2]])], null, null)), [400, 0, 0, ['promotion']]),
    // Sem acumular: promoção de 10,00 perde para cupom de 20,00; e ganha de cupom de 5%
    'delivery_sem_acumulo_vale_o_maior' => fn () => $eq([$short(Discounts::apply($items, 800, [$promo([])], $coupon([]), null)), $short(Discounts::apply($items, 800, [$promo([])], $coupon(['value' => 500]), null))], [[2000, 0, 0, ['coupon']], [1000, 0, 0, ['promotion']]]),
    // Acumulando: 10% de 100 = 10; 20% dos 90 que sobraram = 18; 28,00
    'delivery_acumulando_em_cascata' => fn () => $eq(Discounts::apply($items, 800, [$promo([])], $coupon(['stackable' => true]), null)['store'], 2800),
    'delivery_entrega_gratis_no_maximo_a_taxa' => fn () => $eq($short(Discounts::apply($items, 800, [], $coupon(['kind' => 'free_delivery', 'platform_share_bp' => 10000]), null)), [0, 800, 0, ['coupon']]),
    'delivery_cupom_minimo' => fn () => $eq($err(fn () => Discounts::apply($items, 0, [], $coupon(['min' => 10001]), null)), 'coupon_minimum'),
    // Desconto nunca passa do valor dos produtos
    'delivery_desconto_nao_fica_negativo' => fn () => $eq(Discounts::apply([['product_id' => 1, 'total' => 1000]], 500, [], $coupon(['kind' => 'fixed', 'value' => 5000]), null)['store'], 1000),
    'delivery_pontos' => fn () => $eq([$short(Discounts::apply($items, 0, [], null, ['points' => 100, 'cents' => 1000])), $short(Discounts::apply($items, 0, [], $coupon([]), ['points' => 100, 'cents' => 1000]))], [[1000, 0, 100, ['loyalty']], [2000, 0, 0, ['coupon']]]),
    // Sexta das 22h às 2h: vale 1h do sábado, porque começou na sexta; não vale 1h da sexta
    'delivery_promocao_vira_a_madrugada' => fn () => $eq([Discounts::runsNow(['fri'], '22:00', '02:00', 'sat', 'fri', '01:00'), Discounts::runsNow(['fri'], '22:00', '02:00', 'fri', 'thu', '01:00'), Discounts::runsNow(['fri'], null, null, 'fri', 'thu', '01:00')], [true, false, true]),

    // R$ 100,00 − R$ 10,00 pagos pela loja = 90,00 × 12% + 0,50 = 11,30
    'delivery_comissao' => fn () => $eq(Commission::amount(['percent_bp' => 1200, 'fixed_cents' => 50], Commission::base(10000, 1000)), 1130),
    'delivery_sem_regra_nao_cobra' => fn () => $eq(Commission::amount(Commission::pick([]), 10000), 0),
    'delivery_regra_mais_especifica' => fn () => $eq(array_map(fn ($r) => Commission::pick($r)['id'], [
        [['id' => 1, 'scope' => 'global', 'promo' => true], ['id' => 2, 'scope' => 'category', 'promo' => false], ['id' => 3, 'scope' => 'store', 'promo' => false]],
        [['id' => 1, 'scope' => 'global', 'promo' => false], ['id' => 4, 'scope' => 'global', 'promo' => true]]]), [3, 4]),

    'delivery_cliente_so_cancela_antes_do_aceite' => fn () => $eq([OrderFlow::can($delivery, 'received', 'cancelled', 'customer'), OrderFlow::can($delivery, 'accepted', 'cancelled', 'customer'), OrderFlow::can($delivery, 'preparing', 'cancelled', 'store')], [true, false, true]),
    'delivery_pagamento_so_pelo_provedor' => fn () => $eq(array_map(fn ($a) => OrderFlow::can($delivery, 'awaiting_payment', 'payment_approved', $a), ['payment', 'store', 'customer', 'staff']), [true, false, false, false]),
    'delivery_retirada_nao_tem_entregador' => fn () => $eq([OrderFlow::can($pickup, 'preparing', 'ready_pickup', 'store'), OrderFlow::can($pickup, 'preparing', 'awaiting_courier', 'store'), OrderFlow::can($delivery, 'preparing', 'ready_pickup', 'store')], [true, false, false]),
    'delivery_reembolso_so_do_que_foi_pago_aqui' => fn () => $eq([OrderFlow::can($delivery, 'delivered', 'refund_requested', 'customer'), OrderFlow::can($pickup, 'delivered', 'refund_requested', 'customer'), OrderFlow::can($delivery, 'refund_requested', 'refunded', 'store')], [true, false, false]),
    'delivery_reembolso_negado_so_volta_se_entregou' => fn () => $eq([OrderFlow::can($delivery + ['was_delivered' => true], 'refund_requested', 'delivered', 'store'), OrderFlow::can($delivery, 'refund_requested', 'delivered', 'store')], [true, false]),

    // (5 + 4 + 4 + 5 + 3) ÷ 5 = 4,20
    'delivery_nota' => fn () => $eq([Rating::score(Rating::STORE, ['quality' => 5, 'service' => 4, 'prep' => 4, 'packaging' => 5, 'value' => 3]), $err(fn () => Rating::score(Rating::COURIER, ['courtesy' => 6]))], [420, 'invalid_score']),
];
