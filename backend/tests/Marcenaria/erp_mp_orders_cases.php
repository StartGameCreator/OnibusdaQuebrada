<?php

use App\Domains\Marcenaria\Payments\MpOrders;

/** API de Orders do Mercado Pago no PDV (ADR-075) — formatos da documentação oficial, conferidos à mão. */
return [
    'mp_orders_formato_e_corpo' => function () {
        $f = [];
        MpOrders::money(2400) === '24.00' || $f[] = '24,00 → "24.00"';
        MpOrders::money(5) === '0.05' || $f[] = '0,05 → "0.05"';
        MpOrders::money(1234567) === '12345.67' || $f[] = 'milhar sem separador';
        MpOrders::cents('24.00') === 2400 || $f[] = '"24.00" → 2400';
        MpOrders::cents('0.1') === 10 || $f[] = '"0.1" → 10';
        MpOrders::reference(42, 'aB-9_x!') === 'pdv-42-aB9x' || $f[] = 'referência só com letras e números';
        strlen(MpOrders::reference(1, str_repeat('a', 100))) === 64 || $f[] = 'referência até 64';
        $p = MpOrders::pointBody('pdv-1-x', 2400, 'NEWLAND_N950__N950NCB801293324', 'credit_card', false, 'Venda');
        ($p['type'] === 'point' && $p['transactions']['payments'][0]['amount'] === '24.00' && $p['config']['point']['print_on_terminal'] === 'no_ticket'
            && $p['config']['payment_method']['default_type'] === 'credit_card' && $p['expiration_time'] === 'PT15M') || $f[] = 'corpo Point';
        ! isset(MpOrders::pointBody('r', 1, 't', 'boleto', true, 'x')['config']['payment_method']) || $f[] = 'tipo inválido não vai';
        $x = MpOrders::pixBody('pdv-2-y', 5000, 'cliente@exemplo.com', 10);
        ($x['type'] === 'online' && $x['processing_mode'] === 'automatic' && $x['total_amount'] === '50.00' && $x['transactions']['payments'][0]['payment_method'] === ['id' => 'pix', 'type' => 'bank_transfer']
            && $x['transactions']['payments'][0]['expiration_time'] === 'PT30M' && $x['payer']['email'] === 'cliente@exemplo.com') || $f[] = 'corpo Pix (validade mínima 30 min)';

        return $f;
    },
    'mp_orders_estado_nunca_aprova_divergente' => function () {
        $f = [];
        $base = ['external_reference' => 'pdv-1-x', 'total_amount' => '24.00', 'transactions' => ['payments' => [['id' => 'PAY01', 'amount' => '24.00']]]];
        MpOrders::state($base + ['status' => 'processed', 'status_detail' => 'accredited'], 2400, 'pdv-1-x', 'pix')['status'] === 'approved' || $f[] = 'processed = aprovado';
        MpOrders::state($base + ['status' => 'action_required', 'status_detail' => 'waiting_transfer'], 2400, 'pdv-1-x', 'pix')['status'] === 'pending' || $f[] = 'Pix aguardando';
        MpOrders::state($base + ['status' => 'action_required', 'status_detail' => 'action_required'], 2400, 'pdv-1-x', 'point')['status'] === 'needs_check' || $f[] = 'Point: conferir no terminal';
        MpOrders::state($base + ['status' => 'at_terminal'], 2400, 'pdv-1-x', 'point')['status'] === 'pending' || $f[] = 'no terminal';
        MpOrders::state($base + ['status' => 'expired'], 2400, 'pdv-1-x', 'point')['status'] === 'expired' || $f[] = 'expirou';
        MpOrders::state($base + ['status' => 'canceled'], 2400, 'pdv-1-x', 'point')['status'] === 'cancelled' || $f[] = 'cancelada';
        MpOrders::state($base + ['status' => 'refunded'], 2400, 'pdv-1-x', 'point')['status'] === 'refunded' || $f[] = 'estornada';
        MpOrders::state($base + ['status' => 'processed'], 2500, 'pdv-1-x', 'pix')['status'] === 'error' || $f[] = 'valor diferente nunca aprova';
        MpOrders::state($base + ['status' => 'processed'], 2400, 'pdv-9-z', 'pix')['status'] === 'error' || $f[] = 'referência diferente nunca aprova';
        $pt = ['external_reference' => 'r', 'status' => 'processed', 'transactions' => ['payments' => [['amount' => '10.00']]]];
        MpOrders::state($pt, 1000, 'r', 'point')['status'] === 'approved' || $f[] = 'Point sem total_amount usa o valor do pagamento';

        return $f;
    },
];
