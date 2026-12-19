<?php

use App\Domains\Marcenaria\Engine\CashFlow;
use App\Domains\Marcenaria\Engine\OrderFlow;

/**
 * Fluxo de caixa (contas feitas à mão), hoje = 2026-12-14, meses 2026-12 e 2027-01:
 *   dez: recebido 300000 (pedido) ; pago 150000 (aluguel) ; a receber 50000 (vence 10/12 → vencido) ; a pagar 20000 (vence 20/12)
 *   jan: a pagar 150000 (aluguel) ; um lançamento cancelado de 99999 é ignorado
 *   dez: realizado 150000; previsto 150000 + 50000 − 20000 = 180000 ; saldo previsto 180000
 *   jan: previsto −150000 ; saldo previsto 30000 ; vencidos: a receber 50000, a pagar 0
 */
return [
    'fluxo_de_caixa_contas_a_mao' => function () {
        $tx = [
            ['kind' => 'receivable', 'amount_cents' => 300000, 'due_on' => '2026-12-05', 'paid_on' => '2026-12-05', 'status' => 'paid'],
            ['kind' => 'payable', 'amount_cents' => 150000, 'due_on' => '2026-12-10', 'paid_on' => '2026-12-09', 'status' => 'paid'],
            ['kind' => 'receivable', 'amount_cents' => 50000, 'due_on' => '2026-12-10', 'paid_on' => null, 'status' => 'open'],
            ['kind' => 'payable', 'amount_cents' => 20000, 'due_on' => '2026-12-20', 'paid_on' => null, 'status' => 'open'],
            ['kind' => 'payable', 'amount_cents' => 150000, 'due_on' => '2027-01-10', 'paid_on' => null, 'status' => 'open'],
            ['kind' => 'payable', 'amount_cents' => 99999, 'due_on' => '2027-01-11', 'paid_on' => null, 'status' => 'cancelled'],
        ];
        $s = (new CashFlow)->summary($tx, '2026-12-14', '2026-12', 2);
        $f = [];
        [$dez, $jan] = $s['months'];
        $dez['net_realized'] === 150000 || $f[] = 'dez realizado '.$dez['net_realized'];
        $dez['net_projected'] === 180000 || $f[] = 'dez previsto '.$dez['net_projected'];
        $jan['net_projected'] === -150000 || $f[] = 'jan previsto '.$jan['net_projected'];
        $jan['balance_projected'] === 30000 || $f[] = 'saldo jan '.$jan['balance_projected'];
        $s['overdue'] === ['receivable' => 50000, 'payable' => 0] || $f[] = 'vencidos '.json_encode($s['overdue']);
        $s['totals']['to_pay'] === 170000 || $f[] = 'total a pagar '.$s['totals']['to_pay'];

        return $f;
    },
    'pedido_acabamento' => function () {
        $f = [];
        OrderFlow::can('in_production', 'finishing') || $f[] = 'produção → acabamento';
        OrderFlow::can('finishing', 'ready') || $f[] = 'acabamento → pronto';
        OrderFlow::can('finishing', 'completed') && $f[] = 'acabamento direto para concluído';
        (OrderFlow::PROJECT_STATUS['finishing'] ?? null) === 'finishing' || $f[] = 'projeto em acabamento';

        return $f;
    },
];
