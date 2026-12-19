<?php

use App\Domains\Barbearia\Engine\BbError;
use App\Domains\Barbearia\Engine\Commission;
use App\Domains\Barbearia\Engine\Coupon;
use App\Domains\Barbearia\Engine\Policy;
use App\Domains\Barbearia\Engine\QueueEta;
use App\Domains\Barbearia\Engine\Slots;

/** Barbeiros da Quebrada (ADR-088) — motores conferidos à mão. */
return [
    'horarios_livres' => function () {
        $f = [];
        $shop = Slots::normalizeWeek(['tue' => [['09:00', '19:00']]]);
        $barb = Slots::normalizeWeek(['tue' => [['13:00', '18:00'], ['08:00', '12:00']]]);
        $barb['tue'] === [['08:00', '12:00'], ['13:00', '18:00']] || $f[] = 'ordena faixas';
        // janela = 09–12 e 13–18; ocupado 10:00–10:40 e 13:00–13:30; corte 30 min, passo 30
        $busy = [[600, 640], [780, 810]];
        $got = Slots::available($shop, $barb, 'tue', $busy, 30, 30);
        $want = ['09:00', '09:30', '10:40', '11:10', '13:30', '14:00', '14:30', '15:00', '15:30', '16:00', '16:30', '17:00', '17:30'];
        $got === $want || $f[] = 'livres: '.json_encode($got);
        Slots::available($shop, $barb, 'wed', [], 30, 30) === [] || $f[] = 'dia fechado sem horário';
        // não antes de 15:10 (antecedência mínima)
        Slots::available($shop, $barb, 'tue', [], 60, 30, 910) === ['15:30', '16:00', '16:30', '17:00'] || $f[] = 'antecedência: '.json_encode(Slots::available($shop, $barb, 'tue', [], 60, 30, 910));
        // serviço de 90 min não cabe em janela de 60
        Slots::available(['mon' => [['09:00', '10:00']]], ['mon' => [['09:00', '10:00']]], 'mon', [], 90, 15) === [] || $f[] = 'não cabe';
        Slots::overlaps(600, 630, 630, 660) === false || $f[] = 'fim exclusivo';
        Slots::overlaps(600, 631, 630, 660) === true || $f[] = 'sobreposição de 1 min';
        try {
            Slots::normalizeWeek(['mon' => [['09:00', '12:00'], ['11:00', '13:00']]]);
            $f[] = 'aceitou sobreposição';
        } catch (BbError) {
        }
        try {
            Slots::normalizeWeek(['mon' => [['10:00', '09:00']]]);
            $f[] = 'aceitou início depois do fim';
        } catch (BbError) {
        }
        try {
            Slots::normalizeWeek(['mon' => [['25:00', '26:00']]]);
            $f[] = 'aceitou hora inválida';
        } catch (BbError) {
        }

        return $f;
    },
    'comissao_com_desconto' => function () {
        $f = [];
        // corte 50,00 (barbeiro 1, 40%), barba 30,00 (barbeiro 2, 50%), pomada 20,00 (barbeiro 1, 10%); desconto 10,00
        $r = Commission::split([
            ['kind' => 'service', 'total_cents' => 5000, 'member_id' => 1, 'bp' => 4000],
            ['kind' => 'service', 'total_cents' => 3000, 'member_id' => 2, 'bp' => 5000],
            ['kind' => 'product', 'total_cents' => 2000, 'member_id' => 1, 'bp' => 1000],
        ], 1000);
        array_column($r, 'discount_cents') === [500, 300, 200] || $f[] = 'rateio: '.json_encode(array_column($r, 'discount_cents'));
        array_column($r, 'net_cents') === [4500, 2700, 1800] || $f[] = 'líquido';
        array_column($r, 'commission_cents') === [1800, 1350, 180] || $f[] = 'comissão: '.json_encode(array_column($r, 'commission_cents'));
        $s = Commission::byMember($r);
        $s === [['member_id' => 1, 'services' => 1, 'products' => 1, 'net_cents' => 6300, 'commission_cents' => 1980],
            ['member_id' => 2, 'services' => 1, 'products' => 0, 'net_cents' => 2700, 'commission_cents' => 1350]] || $f[] = 'resumo: '.json_encode($s);
        // desconto que não divide exato: 3 itens de 1000, desconto 100 → 33, 33, 34
        array_column(Commission::split(array_fill(0, 3, ['kind' => 'service', 'total_cents' => 1000, 'member_id' => null]), 100), 'discount_cents') === [33, 33, 34] || $f[] = 'resto no último';
        // sem barbeiro não tem comissão; arredonda para baixo (333 × 33,33% = 110,98 → 110)
        Commission::split([['kind' => 'service', 'total_cents' => 333, 'member_id' => 5, 'bp' => 3333]], 0)[0]['commission_cents'] === 110 || $f[] = 'arredondamento';
        try {
            Commission::split([['kind' => 'service', 'total_cents' => 100]], 200);
            $f[] = 'desconto maior que total';
        } catch (BbError) {
        }

        return $f;
    },
    'cupom' => function () {
        $f = [];
        $now = 1_800_000_000;
        $c = ['active' => true, 'kind' => 'percent', 'value' => 1500, 'min_cents' => 3000, 'max_uses' => 10, 'per_user' => 1, 'starts_at' => $now - 10, 'ends_at' => $now + 10];
        Coupon::apply($c, 5000, $now, 0, 0) === ['ok' => true, 'cents' => 750, 'reason' => null] || $f[] = '15% de 50';
        Coupon::apply($c, 2000, $now, 0, 0)['ok'] === false || $f[] = 'mínimo';
        Coupon::apply($c, 5000, $now, 1, 0)['reason'] === 'Você já usou este cupom.' || $f[] = 'por cliente';
        Coupon::apply($c, 5000, $now, 0, 10)['ok'] === false || $f[] = 'esgotado';
        Coupon::apply($c, 5000, $now + 11, 0, 0)['reason'] === 'Este cupom expirou.' || $f[] = 'expirado';
        Coupon::apply(['active' => true, 'kind' => 'fixed', 'value' => 9000], 5000, $now, 0, 0)['cents'] === 5000 || $f[] = 'fixo limitado ao subtotal';
        Coupon::normalizeCode(' corte-10 ') === 'CORTE10' || $f[] = 'código';

        return $f;
    },
    'fila_estimativa' => function () {
        $f = [];
        // barbeiro 1 livre em 10 min, barbeiro 2 livre agora; fila: 30, 20, 40 (esta quer o barbeiro 1)
        $r = QueueEta::estimate([1 => 10, 2 => 0], [['duration' => 30, 'member_id' => null], ['duration' => 20, 'member_id' => null], ['duration' => 40, 'member_id' => 1]]);
        $r === [0, 10, 30] || $f[] = 'estimativa: '.json_encode($r);
        QueueEta::estimate([], [['duration' => 30, 'member_id' => null]]) === [null] || $f[] = 'sem barbeiro';

        return $f;
    },
    'sinal_e_cancelamento' => function () {
        $f = [];
        Policy::deposit(6000, 'percent', 3000) === 1800 || $f[] = '30% de 60';
        Policy::deposit(6000, 'none') === 0 || $f[] = 'sem sinal';
        Policy::deposit(6000, 'full') === 6000 || $f[] = 'total';
        $start = 1_800_000_000;
        Policy::customerCanCancel($start, $start - 3 * 3600, 2) === true || $f[] = 'cancela 3h antes com janela 2h';
        Policy::customerCanCancel($start, $start - 3600, 2) === false || $f[] = 'não cancela 1h antes';
        Policy::refundOnCancel(true, false) === true || $f[] = 'barbearia cancela devolve';
        Policy::refundOnCancel(false, false) === false || $f[] = 'cliente fora do prazo não devolve';

        return $f;
    },
];
