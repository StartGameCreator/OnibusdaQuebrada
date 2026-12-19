<?php

use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Mrp;
use App\Domains\Marcenaria\Engine\Scheduler;
use App\Domains\Marcenaria\Engine\ShopFloor;

/** PCP, MRP e qualidade (ADR-077) — contas feitas à mão. Dia 0 = segunda-feira, expediente das 8h (480 min). */
$cal = ['weekday0' => 1, 'workdays' => [1, 2, 3, 4, 5], 'day_start' => 480, 'day_minutes' => 480];

return [
    'pcp_programacao_capacidade_finita' => function () use ($cal) {
        $f = [];
        $s = new Scheduler($cal);
        $ops = [
            1 => ['minutes' => 300, 'center' => 10, 'deps' => [], 'prio' => 3, 'due' => null, 'earliest' => 0, 'seq' => 1],
            2 => ['minutes' => 300, 'center' => 10, 'deps' => [1], 'prio' => 3, 'due' => null, 'earliest' => 0, 'seq' => 2],
            3 => ['minutes' => 120, 'center' => 20, 'deps' => [1], 'prio' => 3, 'due' => null, 'earliest' => 0, 'seq' => 3],
            4 => ['minutes' => 60, 'center' => null, 'deps' => [2, 3], 'prio' => 3, 'due' => 2879, 'earliest' => 0, 'seq' => 4],
            5 => ['minutes' => 200, 'center' => 10, 'deps' => [], 'prio' => 1, 'due' => null, 'earliest' => 0, 'seq' => 5],
        ];
        $r = $s->plan($ops, [10 => 480, 20 => 240]);
        $p = $r['plan'];
        [$p[5]['start'], $p[5]['end']] === [480, 680] || $f[] = 'urgente primeiro na máquina (480–680): '.json_encode($p[5]);
        [$p[1]['start'], $p[1]['end']] === [680, 1940] || $f[] = 'op 1 atravessa para terça (680–1940): '.json_encode($p[1]);
        [$p[2]['start'], $p[2]['end']] === [1940, 2240] || $f[] = 'op 2 depois da 1 (1940–2240): '.json_encode($p[2]);
        [$p[3]['start'], $p[3]['end']] === [1940, 2060] || $f[] = 'op 3 em outra máquina, em paralelo (1940–2060): '.json_encode($p[3]);
        [$p[4]['start'], $p[4]['end'], $p[4]['late']] === [2240, 2300, false] || $f[] = 'op 4 espera 2 e 3 (2240–2300, no prazo): '.json_encode($p[4]);
        $r['unscheduled'] === [] || $f[] = 'sem pendências';
        $load = $s->load([['key' => 10, 'start' => 480, 'end' => 680], ['key' => 10, 'start' => 680, 'end' => 1940], ['key' => 10, 'start' => 1940, 'end' => 2240]], [10 => 480]);
        $load[10] === [0 => 480, 1 => 320] || $f[] = 'carga da máquina 480/320: '.json_encode($load);
        $c = $s->plan([1 => ['minutes' => 10, 'center' => null, 'deps' => [2], 'prio' => 3, 'due' => null, 'earliest' => 0, 'seq' => 1],
            2 => ['minutes' => 10, 'center' => null, 'deps' => [1], 'prio' => 3, 'due' => null, 'earliest' => 0, 'seq' => 2]], []);
        $c['unscheduled'] === [1, 2] || $f[] = 'dependência circular fica de fora';

        return $f;
    },
    'pcp_fim_de_semana_e_atraso' => function () use ($cal) {
        $f = [];
        $s = new Scheduler(['weekday0' => 5] + $cal); // dia 0 = sexta
        $s->place(0, 600, 480) === [480, 4920] || $f[] = 'sexta 8h + 600 min termina segunda 10h (4920): '.json_encode($s->place(0, 600, 480));
        $s->place(1500, 0, 480) === [4800, 4800] || $f[] = 'sábado normaliza para segunda 8h';
        $r = $s->plan([7 => ['minutes' => 600, 'center' => null, 'deps' => [], 'prio' => 3, 'due' => 1439, 'earliest' => 0, 'seq' => 1]], []);
        $r['plan'][7]['late'] === true || $f[] = 'passou do prazo de sexta = atrasada';
        try {
            new Scheduler(['workdays' => []] + $cal);
            $f[] = 'sem dia útil deveria falhar';
        } catch (EngineError $e) {
            $e->key === 'no_workdays' || $f[] = 'erro no_workdays';
        }

        return $f;
    },
    'mrp_necessidade_liquida_e_atraso' => function () {
        $f = [];
        $d = [['ref' => 'OP-A', 'date' => '2026-12-16', 'qty' => 6, 'reserved' => 3], ['ref' => 'OP-C', 'date' => '2026-12-30', 'qty' => 4], ['ref' => 'OP-B', 'date' => '2026-12-18', 'qty' => 5]];
        $r = Mrp::item($d, 10, 4, [['ref' => 'PC-1', 'date' => '2026-12-20', 'qty' => 5]], 7, '2026-12-14', true);
        ($r['gross'] === 15.0 && $r['free'] === 6.0 && $r['on_order'] === 5.0 && $r['net'] === 1.0) || $f[] = 'bruta 15, livre 6, pedido 5, líquida 1: '.json_encode(array_intersect_key($r, array_flip(['gross', 'free', 'on_order', 'net'])));
        [$a, $b, $c] = $r['demands'];
        ($a['ref'] === 'OP-A' && $a['from_reserved'] === 3.0 && $a['from_stock'] === 3.0 && $a['delay_days'] === 0) || $f[] = 'A: reserva 3 + estoque 3';
        ($b['ref'] === 'OP-B' && $b['from_stock'] === 3.0 && $b['from_orders'] === 2.0 && $b['available_on'] === '2026-12-20' && $b['delay_days'] === 2) || $f[] = 'B: espera o pedido, 2 dias de atraso: '.json_encode($b);
        ($c['from_orders'] === 3.0 && $c['missing'] === 1.0 && $c['available_on'] === '2026-12-21' && $c['delay_days'] === 0 && $c['buy_by'] === '2026-12-23') || $f[] = 'C: falta 1, comprar até 23/12: '.json_encode($c);
        ($r['order_by'] === '2026-12-23' && $r['late_order'] === false && count($r['delayed']) === 1) || $f[] = 'data ideal de compra 23/12';
        $r2 = Mrp::item([['ref' => 'OP-C', 'date' => '2026-12-22', 'qty' => 4]], 0, 0, [], 10, '2026-12-14', true);
        ($r2['net'] === 4.0 && $r2['demands'][0]['available_on'] === '2026-12-24' && $r2['demands'][0]['delay_days'] === 2 && $r2['late_order'] === true && $r2['order_by'] === '2026-12-12') || $f[] = 'prazo 10 dias: comprar já, 2 dias de atraso: '.json_encode($r2['demands'][0]);
        $r3 = Mrp::item([['ref' => 'X', 'date' => '2026-12-20', 'qty' => 2.5]], 1, 0, [], null, '2026-12-14', false);
        ($r3['net'] === 1.5 && $r3['demands'][0]['available_on'] === null && $r3['demands'][0]['delay_days'] === null && $r3['order_by'] === null) || $f[] = 'sem prazo do fornecedor: disponibilidade desconhecida';

        return $f;
    },
    'qualidade_tempo_custo_e_pareto' => function () {
        $f = [];
        ShopFloor::minutes([['start', 0], ['pause', 600], ['resume', 1200], ['finish', 2100]], 9999) === 25 || $f[] = '10 + 15 = 25 min';
        ShopFloor::minutes([['start', 0]], 90) === 2 || $f[] = 'em andamento conta até agora';
        $c = ShopFloor::reworkCost(240_000, 5_087_500, 28990, null, 45, 9000, 500);
        ($c['material'] === 1368 && $c['labor'] === 6750 && $c['total'] === 8618 && $c['complete']) || $f[] = 'peça 600×400 de chapa R$ 289,90 = 13,68; 45 min a R$ 90/h = 67,50: '.json_encode($c);
        ShopFloor::reworkCost(240_000, null, null, 4500, 0, null, 0)['material'] === 1080 || $f[] = 'por m²: 0,24 × 45,00 = 10,80';
        ShopFloor::reworkCost(240_000, null, null, null, 30, null, 0)['complete'] === false || $f[] = 'sem preço = incompleto';
        $p = ShopFloor::pareto([['cause' => 'cut_error', 'cost' => 100], ['cause' => 'measure', 'cost' => 50], ['cause' => 'edge', 'cost' => 500], ['cause' => 'cut_error', 'cost' => 200]]);
        array_column($p, 'cause') === ['cut_error', 'edge', 'measure'] || $f[] = 'ordem do pareto';
        ($p[0]['count'] === 2 && $p[0]['cost_cents'] === 300 && $p[0]['share_pct'] === 50.0 && $p[1]['cumulative_pct'] === 75.0) || $f[] = 'participação e acumulado';

        return $f;
    },
];
