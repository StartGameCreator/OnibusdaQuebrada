<?php

use App\Domains\Marcenaria\Engine\Kpi;

/** Indicadores do ERP (ADR-073) — contas à mão. */
return [
    'kpi_periodo_anterior_e_variacao' => function () {
        $f = [];
        Kpi::previousPeriod('2026-12-01', '2026-12-14') === ['2026-11-17', '2026-11-30'] || $f[] = '14 dias antes';
        Kpi::previousPeriod('2026-03-01', '2026-03-01') === ['2026-02-28', '2026-02-28'] || $f[] = 'um dia';
        Kpi::change(15000, 10000) === 50.0 || $f[] = '+50%';
        Kpi::change(5000, 10000) === -50.0 || $f[] = '-50%';
        Kpi::change(100, 0) === null || $f[] = 'sem base';

        return $f;
    },
    'kpi_conversao_ticket' => function () {
        $f = [];
        Kpi::conversion(3, 8) === 37.5 || $f[] = '3 de 8 = 37,5%';
        Kpi::conversion(0, 0) === null || $f[] = 'nenhum enviado';
        Kpi::ticket(100001, 2) === 50001 || $f[] = '1000,01 ÷ 2 = 500,005 → 500,01';
        Kpi::ticket(100000, 3) === 33333 || $f[] = '1000 ÷ 3 = 333,33';
        Kpi::ticket(500, 0) === null || $f[] = 'sem vendas';

        return $f;
    },
    'kpi_margem_nao_e_markup' => function () {
        $f = [];
        // venda 8.000,00, custo 5.000,00: lucro 3.000 → margem 37,5% do preço; markup 60% do custo
        Kpi::margin(800000, 500000) === 37.5 || $f[] = 'margem';
        Kpi::markup(800000, 500000) === 60.0 || $f[] = 'markup';
        Kpi::margin(800000, 500000) !== Kpi::markup(800000, 500000) || $f[] = 'margem e markup não podem ser iguais aqui';
        Kpi::contribution(800000, 520000) === ['cents' => 280000, 'pct' => 35.0] || $f[] = 'contribuição';
        Kpi::margin(0, 100) === null && Kpi::markup(100, 0) === null || $f[] = 'divisão por zero';

        return $f;
    },
    'kpi_serie_diaria_completa' => function () {
        $s = Kpi::dailySeries(['2026-12-02' => 1500], '2026-12-01', '2026-12-03');
        $f = [];
        $s === [['day' => '2026-12-01', 'cents' => 0], ['day' => '2026-12-02', 'cents' => 1500], ['day' => '2026-12-03', 'cents' => 0]] || $f[] = json_encode($s);
        count(Kpi::dailySeries([], '2026-01-01', '2026-12-31')) === 365 || $f[] = 'ano inteiro';

        return $f;
    },
];
