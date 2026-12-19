<?php

use App\Domains\Marcenaria\Engine\AfterSales;
use App\Domains\Marcenaria\Engine\RoutePlan;

/** Logística e pós-venda (ADR-080) — contas à mão (1° de longitude no equador ≈ 111,195 km). */
return [
    'rota_mais_curta_e_paradas_sem_coordenada' => function () {
        $f = [];
        abs(RoutePlan::km(0, 0, 0, 1) - 111.195) < 0.01 || $f[] = '1° = 111,195 km';
        $r = RoutePlan::plan(['lat' => 0, 'lng' => 0], [['id' => 'A', 'lat' => 0, 'lng' => 1], ['id' => 'B', 'lat' => 0, 'lng' => -1.1], ['id' => 'C', 'lat' => 0, 'lng' => 2], ['id' => 'X', 'lat' => null, 'lng' => null]]);
        $r['order'] === ['B', 'A', 'C', 'X'] || $f[] = 'vizinho mais próximo daria A-C-B (5,1°); o melhor é B-A-C (4,2°): '.json_encode($r['order']);
        abs($r['total_km'] - 467.0) < 0.2 || $f[] = 'total 4,2° ≈ 467,0 km: '.$r['total_km'];
        $r['unlocated'] === ['X'] || $f[] = 'sem coordenada vai para o fim';
        $r['legs_km'] === [122.3, 233.5, 111.2] || $f[] = 'trechos: '.json_encode($r['legs_km']);
        RoutePlan::plan(['lat' => 0, 'lng' => 0], [])['order'] === [] || $f[] = 'sem paradas';

        return $f;
    },
    'garantia_custo_e_termo' => function () {
        $f = [];
        AfterSales::warranty('2026-09-01', '2026-11-30', '2026-11-20') === ['covered' => true, 'days_left' => 10, 'reason' => 'Dentro da garantia (faltam 10 dia(s)).'] || $f[] = 'dentro';
        AfterSales::warranty('2026-09-01', '2026-11-30', '2026-12-18')['covered'] === false || $f[] = 'vencida';
        AfterSales::warranty(null, null, '2026-12-18')['covered'] === false || $f[] = 'sem garantia';
        $c = AfterSales::cost([1235, 3890], 90, 6000, 2500, 0);
        ($c['parts'] === 5125 && $c['labor'] === 9000 && $c['total'] === 16625 && $c['complete']) || $f[] = 'peças 51,25 + 1h30 a R$ 60 + deslocamento 25: '.json_encode($c);
        AfterSales::cost([null], 0, null, 0, 0)['complete'] === false || $f[] = 'peça sem preço = incompleto';
        AfterSales::cost([], 30, null, 0, 0)['complete'] === false || $f[] = 'sem custo/hora = incompleto';
        $t = AfterSales::term('Marcenaria X', 'PED-1', 'Entrega e montagem', 'Carla', '***.456.789-**', '18/12/2026 15:00', 6, []);
        (str_contains($t['text'], 'Volumes entregues: 6.') && str_contains($t['text'], 'Sem pendências.') && strlen($t['hash']) === 64) || $f[] = 'termo';
        $t['hash'] !== AfterSales::term('Marcenaria X', 'PED-1', 'Entrega e montagem', 'Carla', '***.456.789-**', '18/12/2026 15:00', 6, ['porta riscada'])['hash'] || $f[] = 'pendência muda o código';

        return $f;
    },
];
