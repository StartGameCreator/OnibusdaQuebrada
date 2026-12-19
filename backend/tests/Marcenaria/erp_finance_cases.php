<?php

use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Finance;
use App\Domains\Marcenaria\Engine\ProjectCost;
use App\Domains\Marcenaria\Engine\StatementParser as SP;

/** Financeiro e custeio (ADR-078) — contas feitas à mão. Hoje = 18/12/2026. */
$throws = function (callable $fn, string $key): bool {
    try {
        $fn();
    } catch (EngineError $e) {
        return $e->key === $key;
    }

    return false;
};
$today = '2026-12-18';

return [
    'extrato_valores_e_datas' => function () use ($throws) {
        $f = [];
        foreach (['1.234,56' => 123456, '1,234.56' => 123456, '-12,5' => -1250, 'R$ 10,00' => 1000, '(10,00)' => -1000, '1234.56' => 123456, '1.234' => 123400, '12,345' => 1235, '-123.45' => -12345, '1.234.567' => 123456700] as $in => $want) {
            SP::money($in) === $want || $f[] = "{$in} → {$want} (veio ".SP::money($in).')';
        }
        SP::date('31/12/2026') === '2026-12-31' || $f[] = 'dd/mm/aaaa';
        SP::date('20261231120000[-3:BRT]') === '2026-12-31' || $f[] = 'data OFX';
        SP::date('2026-12-31T10:00:00-03:00') === '2026-12-31' || $f[] = 'ISO';
        $throws(fn () => SP::date('31/02/2026'), 'bad_date') || $f[] = '31/02 recusado';
        $throws(fn () => SP::money('abc'), 'bad_amount') || $f[] = 'texto recusado';

        return $f;
    },
    'extrato_ofx_csv_mercadopago' => function () use ($throws) {
        $f = [];
        $ofx = "OFXHEADER:100\nDATA:OFXSGML\n<OFX><BANKMSGSRSV1><STMTTRNRS><STMTRS><BANKTRANLIST>\n<STMTTRN><TRNTYPE>DEBIT<DTPOSTED>20261215120000[-3:BRT]<TRNAMT>-150.00<FITID>A1<NAME>MADEIREIRA<MEMO>Boleto chapas\n"
            ."<STMTTRN><TRNTYPE>CREDIT<DTPOSTED>20261216<TRNAMT>2500,50<FITID>A2<MEMO>PIX Carla &amp; Cia</STMTTRN>\n</BANKTRANLIST></STMTRS></STMTTRNRS></BANKMSGSRSV1></OFX>";
        $o = SP::ofx($ofx);
        count($o) === 2 || $f[] = '2 lançamentos no OFX';
        ($o[0]['fitid'] === 'A1' && $o[0]['amount_cents'] === -15000 && $o[0]['posted_on'] === '2026-12-15' && $o[0]['description'] === 'MADEIREIRA — Boleto chapas') || $f[] = 'débito: '.json_encode($o[0]);
        ($o[1]['amount_cents'] === 250050 && $o[1]['description'] === 'PIX Carla & Cia') || $f[] = 'crédito com vírgula e entidade: '.json_encode($o[1]);
        $throws(fn () => SP::ofx('<html></html>'), 'not_ofx') || $f[] = 'não-OFX recusado';
        $csv = "Data;Histórico;Crédito;Débito\n15/12/2026;Tarifa;;12,90\n15/12/2026;Tarifa;;12,90\n16/12/2026;PIX recebido;1.000,00;\n";
        $c = SP::csv($csv, ['date' => 0, 'description' => 1, 'credit' => 2, 'debit' => 3]);
        array_column($c, 'amount_cents') === [-1290, -1290, 100000] || $f[] = 'CSV crédito/débito';
        $c[0]['fitid'] !== $c[1]['fitid'] || $f[] = 'duas linhas iguais no mesmo dia não colidem';
        SP::csv($csv, ['date' => 0, 'description' => 1, 'credit' => 2, 'debit' => 3])[1]['fitid'] === $c[1]['fitid'] || $f[] = 'reimportar gera o mesmo id (não duplica)';
        $mp = "DATE,SOURCE_ID,EXTERNAL_REFERENCE,RECORD_TYPE,DESCRIPTION,NET_CREDIT_AMOUNT,NET_DEBIT_AMOUNT,GROSS_AMOUNT,MP_FEE_AMOUNT\n"
            ."2026-12-01T00:00:00-03:00,,,initial_available_balance,,0.00,0.00,0.00,0.00\n"
            ."2026-12-15T10:00:00-03:00,123456789,pdv-9-ab,release,payment,96.01,0.00,100.00,-3.99\n"
            ."2026-12-16T09:00:00-03:00,123456789,pdv-9-ab,release,refund,0.00,96.01,-100.00,3.99\n"
            .",,,total,,96.01,96.01,,\n";
        $m = SP::mercadoPago($mp);
        count($m) === 2 || $f[] = 'só as liberações (2)';
        ($m[0]['amount_cents'] === 9601 && $m[0]['fee_cents'] === 399 && $m[0]['reference'] === '123456789' && $m[0]['posted_on'] === '2026-12-15') || $f[] = 'pagamento líquido 96,01 com tarifa 3,99: '.json_encode($m[0]);
        ($m[1]['amount_cents'] === -9601 && $m[0]['fitid'] !== $m[1]['fitid']) || $f[] = 'devolução com o mesmo SOURCE_ID não colide';
        $throws(fn () => SP::mercadoPago("A,B\n1,2\n"), 'not_mp_report') || $f[] = 'outro CSV recusado';

        return $f;
    },
    'financeiro_situacao_baixa_inadimplencia' => function () use ($today, $throws) {
        $f = [];
        Finance::state('open', 1000, 0, '2026-12-20', $today) === 'forecast' || $f[] = 'previsto';
        Finance::state('open', 1000, 0, '2026-12-17', $today) === 'overdue' || $f[] = 'vencido';
        Finance::state('partial', 1000, 400, '2026-12-20', $today) === 'partial' || $f[] = 'parcial';
        Finance::state('partial', 1000, 1000, '2026-12-01', $today) === 'settled' || $f[] = 'liquidado pelo principal';
        Finance::state('reversed', 1000, 1000, '2026-12-01', $today) === 'reversed' || $f[] = 'estornado';
        Finance::settle(10000, 10150, 150, 0) === ['principal' => 10000, 'remaining' => 0] || $f[] = 'juros não abatem principal';
        Finance::settle(10000, 9500, 0, 500) === ['principal' => 10000, 'remaining' => 0] || $f[] = 'desconto abate sem dinheiro';
        Finance::settle(10000, 4000, 0, 0)['remaining'] === 6000 || $f[] = 'baixa parcial';
        $throws(fn () => Finance::settle(10000, 10001, 0, 0), 'over_settlement') || $f[] = 'não passa do saldo';
        $a = Finance::aging([['due' => '2026-12-10', 'open' => 5000], ['due' => '2026-10-01', 'open' => 7000], ['due' => '2026-08-01', 'open' => 3000], ['due' => '2026-12-18', 'open' => 999]], $today);
        ($a['cents'] === ['1_30' => 5000, '31_60' => 0, '61_90' => 7000, '90_plus' => 3000] && $a['total_cents'] === 15000) || $f[] = 'faixas 8, 78 e 139 dias (vence hoje não conta): '.json_encode($a);

        return $f;
    },
    'financeiro_dre_projecao_conciliacao' => function () use ($today) {
        $f = [];
        $d = Finance::dre([['group' => 'revenue', 'kind' => 'receivable', 'cents' => 100000], ['group' => 'deductions', 'kind' => 'payable', 'cents' => 5000],
            ['group' => 'cost', 'kind' => 'payable', 'cents' => 40000], ['group' => 'cost', 'kind' => 'receivable', 'cents' => 2000], ['group' => 'expense', 'kind' => 'payable', 'cents' => 20000],
            ['group' => 'financial', 'kind' => 'payable', 'cents' => 1000], ['group' => 'off', 'kind' => 'receivable', 'cents' => 50000]]);
        ($d['net_revenue'] === 95000 && $d['cost'] === 38000 && $d['gross_profit'] === 57000 && $d['operating_result'] === 37000 && $d['result'] === 36000) || $f[] = 'DRE: '.json_encode($d);
        ($d['gross_margin_pct'] === 60.0 && $d['net_margin_pct'] === 37.9) || $f[] = 'margens sobre a receita líquida';
        $p = Finance::projection(10000, [['date' => '2026-12-10', 'cents' => -3000], ['date' => '2026-12-20', 'cents' => -9000], ['date' => '2026-12-21', 'cents' => 5000]], $today, 5);
        ($p['days'][0]['balance'] === 7000 && $p['days'][2]['balance'] === -2000 && $p['days'][3]['balance'] === 3000) || $f[] = 'saldo dia a dia (vencido entra hoje)';
        ($p['first_negative'] === '2026-12-20' && $p['min']['balance'] === -2000) || $f[] = 'primeiro dia negativo';
        $m = Finance::match(-15000, '2026-12-15', 'MADEIREIRA Boleto chapas', [['id' => 1, 'cents' => -15000, 'date' => '2026-12-14', 'text' => 'Madeireira Exemplo'],
            ['id' => 2, 'cents' => -15000, 'date' => '2026-12-15', 'text' => 'Aluguel'], ['id' => 3, 'cents' => -15001, 'date' => '2026-12-15', 'text' => 'Madeireira'], ['id' => 4, 'cents' => -15000, 'date' => '2026-11-01', 'text' => 'Madeireira']]);
        array_column($m, 'id') === [1, 2] || $f[] = 'valor exato, até 7 dias, texto desempata: '.json_encode($m);

        return $f;
    },
    'custeio_margem_nao_e_markup' => function () {
        $f = [];
        $c = ProjectCost::compare(1_000_000, ['sheets' => 300000, 'labor' => 200000], ['sheets' => 320000, 'labor' => null, 'rework' => 15000]);
        ($c['planned_total'] === 500000 && $c['actual_total'] === 335000) || $f[] = 'totais';
        ($c['planned']['margin_pct'] === 50.0 && $c['planned']['markup_pct'] === 100.0) || $f[] = 'margem 50% ≠ markup 100%';
        ($c['actual']['profit'] === 665000 && $c['actual']['margin_pct'] === 66.5 && $c['actual']['markup_pct'] === 198.5) || $f[] = 'realizado: '.json_encode($c['actual']);
        $c['actual_incomplete'] === ['Horas de trabalho'] || $f[] = 'sem dado não vira zero';
        $sheets = $c['rows'][0];
        ($sheets['deviation'] === 20000 && $sheets['deviation_pct'] === 6.7) || $f[] = 'desvio das chapas +6,7%';
        ProjectCost::machine(45, 9000, 7.5, 95) === ['machine' => 6750, 'energy' => 535] || $f[] = 'máquina 67,50 e energia 5,625 kWh × 0,95 = 5,35';
        ProjectCost::machine(45, null, null, 95) === ['machine' => null, 'energy' => null] || $f[] = 'sem custo/hora nem potência = null';

        return $f;
    },
];
