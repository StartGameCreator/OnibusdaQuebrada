<?php

use App\Domains\Marcenaria\Engine\ChargeDecision;

/** Cobrança de segundo nível (ADR-070): tudo liberado por padrão; regras ligadas só pela equipe. */
return [
    'cobranca_liberada_por_padrao' => function () {
        $f = [];
        $off = ['enabled' => false, 'payer' => 'workshop', 'price_cents' => 500, 'free_quota_month' => null];
        ChargeDecision::decide($off, 999, null, false, 0)['mode'] === 'free' || $f[] = 'desligada cobrou';
        $noPrice = ['enabled' => true, 'payer' => 'workshop', 'price_cents' => null, 'free_quota_month' => null];
        ChargeDecision::decide($noPrice, 5, null, false, 0)['mode'] === 'free' || $f[] = 'sem preço cobrou';

        return $f;
    },
    'cobranca_franquia_carteira_e_orcamento' => function () {
        $f = [];
        $w = ['enabled' => true, 'payer' => 'workshop', 'price_cents' => 300, 'free_quota_month' => 2];
        ChargeDecision::decide($w, 1, null, false, 0)['mode'] === 'quota' || $f[] = '2º uso devia estar na franquia';
        ChargeDecision::decide($w, 2, null, false, 299)['mode'] === 'blocked' || $f[] = 'saldo 2,99 < 3,00 devia bloquear';
        $d = ChargeDecision::decide($w, 2, null, false, 300);
        $d['mode'] === 'wallet' && $d['amount_cents'] === 300 || $f[] = 'carteira com saldo exato';
        ChargeDecision::decide($w, 4, 5, false, 0)['mode'] === 'quota' || $f[] = 'franquia do plano (5) vale mais que a da regra (2)';
        $c = ['enabled' => true, 'payer' => 'customer', 'price_cents' => 1000, 'free_quota_month' => 0];
        $o = ChargeDecision::decide($c, 0, null, true, 0);
        $o['mode'] === 'order' && $o['amount_cents'] === 1000 && $o['payer'] === 'customer' || $f[] = 'cliente com projeto vai para o orçamento';
        ChargeDecision::decide($c, 0, null, false, 0)['mode'] === 'blocked' || $f[] = 'cliente sem projeto e sem saldo';
        ChargeDecision::decide($c, 0, null, false, 1000)['mode'] === 'wallet' || $f[] = 'cliente sem projeto paga com a carteira';

        return $f;
    },
];
