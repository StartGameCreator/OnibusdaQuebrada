<?php

use App\Domains\Marcenaria\Engine\CuttingOptimizer;
use App\Domains\Marcenaria\Engine\ParametricEngine;

/**
 * Plano de corte (ADR-065). Contas à mão: chapa 2750 × 1850, refilo 10, serra 4 → área útil 2730 × 1830.
 * Com a folga da serra entre peças, cabem 2 peças de 1000 no comprimento (2×1000 + 4 ≤ 2730) e 3 de 600 na largura
 * (3×600 + 2×4 = 1808 ≤ 1830). Sobra uma faixa de 2730 − 2008 = 722 mm onde 1 peça girada (600 × 1000) ainda entra.
 */
$sheet = ['length' => 2750, 'width' => 1850, 'grain' => false];
$o = fn (array $x = []) => $x + ['kerf' => 4, 'trim' => 10];

/** Invariantes: cada peça uma vez, dentro da área útil, sem sobreposição e com a folga da serra; veio respeitado. */
$invariants = function (array $plan, array $pieces, bool $sheetGrain = false): array {
    $f = [];
    $k = $plan['kerf'];
    $want = [];
    foreach ($pieces as $p) {
        $want[$p['code']] = ['n' => $p['quantity'], 'l' => $p['length'], 'w' => $p['width'], 'grain' => $p['grain'] ?? 'none'];
    }
    $seen = [];
    foreach ($plan['sheets'] as $s) {
        $t = $s['source'] === 'sheet' ? $plan['trim'] : 0;
        $ps = $s['placements'];
        foreach ($ps as $a) {
            $seen[$a['code']] = ($seen[$a['code']] ?? 0) + 1;
            $w = $want[$a['code']];
            $dims = $a['rotated'] ? [$a['width'], $a['length']] : [$a['length'], $a['width']];
            if ($dims !== [$w['l'], $w['w']]) {
                $f[] = "{$a['code']} com medida trocada";
            }
            if ($a['rotated'] && $sheetGrain && $w['grain'] === 'length') {
                $f[] = "{$a['code']} girada contra o veio";
            }
            if ($a['x'] < $t || $a['y'] < $t || $a['x'] + $a['length'] > $s['length'] - $t || $a['y'] + $a['width'] > $s['width'] - $t) {
                $f[] = "{$a['code']} fora da área útil da chapa {$s['index']}";
            }
            foreach ($ps as $b) {
                if ($a === $b) {
                    continue;
                }
                $sepX = $a['x'] + $a['length'] + $k <= $b['x'] || $b['x'] + $b['length'] + $k <= $a['x'];
                $sepY = $a['y'] + $a['width'] + $k <= $b['y'] || $b['y'] + $b['width'] + $k <= $a['y'];
                if (! $sepX && ! $sepY) {
                    $f[] = "{$a['code']}/{$a['i']} encosta ou sobrepõe {$b['code']}/{$b['i']} na chapa {$s['index']} (sem a folga da serra)";
                }
            }
            foreach ($s['leftovers'] as $l) {
                if (! ($l['x'] >= $a['x'] + $a['length'] || $l['x'] + $l['length'] <= $a['x'] || $l['y'] >= $a['y'] + $a['width'] || $l['y'] + $l['width'] <= $a['y'])) {
                    $f[] = "sobra sobre a peça {$a['code']}";
                }
            }
        }
    }
    foreach ($want as $c => $w) {
        if (($seen[$c] ?? 0) !== $w['n']) {
            $f[] = "{$c}: esperava {$w['n']} no plano, veio ".($seen[$c] ?? 0);
        }
    }

    return array_values(array_unique($f));
};

$six = [['code' => 'A', 'length' => 1000, 'width' => 600, 'quantity' => 6]];
$seven = [['code' => 'A', 'length' => 1000, 'width' => 600, 'quantity' => 7, 'grain' => 'length']];

return [
    'corte_6_pecas_uma_chapa' => function () use ($sheet, $o, $six, $invariants) {
        $f = [];
        foreach (['maxrects', 'guillotine'] as $a) {
            $p = (new CuttingOptimizer)->optimize($six, $sheet, $o(['algorithm' => $a]));
            $p['totals']['sheets'] === 1 || $f[] = "{$a}: esperava 1 chapa, veio {$p['totals']['sheets']}";
            // 6 × 1000 × 600 = 3,6 m² / (2750 × 1850 = 5,0875 m²) = 70,76 %
            abs($p['totals']['utilization'] - 70.76) < 0.01 || $f[] = "{$a}: aproveitamento {$p['totals']['utilization']}";
            array_push($f, ...array_map(fn ($x) => "{$a}: {$x}", $invariants($p, $six)));
        }

        return $f;
    },
    'corte_7_pecas_com_giro_cabem_em_uma' => function () use ($sheet, $o, $seven, $invariants) {
        $p = (new CuttingOptimizer)->optimize($seven, $sheet, $o(['algorithm' => 'maxrects']));
        $f = $invariants($p, $seven);
        $p['totals']['sheets'] === 1 || $f[] = "esperava 1 chapa (6 + 1 girada na faixa de 722 mm), veio {$p['totals']['sheets']}";

        return $f;
    },
    'corte_7_pecas_veio_trava_giro' => function () use ($sheet, $o, $seven, $invariants) {
        $p = (new CuttingOptimizer)->optimize($seven, ['grain' => true] + $sheet, $o(['algorithm' => 'maxrects']));
        $f = $invariants($p, $seven, true);
        $p['totals']['sheets'] === 2 || $f[] = "com veio, esperava 2 chapas, veio {$p['totals']['sheets']}";

        return $f;
    },
    'corte_peca_maior_que_chapa' => function () use ($sheet, $o) {
        $p = (new CuttingOptimizer)->optimize([['code' => 'X', 'length' => 3000, 'width' => 500, 'quantity' => 1]], $sheet, $o());

        return ! $p['ok'] && $p['errors'][0]['code'] === 'piece_too_big' && $p['totals']['sheets'] === 0 ? [] : ['deveria recusar peça de 3000 mm'];
    },
    'corte_usa_retalho_antes_da_chapa' => function () use ($sheet, $o) {
        $p = (new CuttingOptimizer)->optimize([['code' => 'A', 'length' => 1000, 'width' => 600, 'quantity' => 1]], $sheet, $o(), [['id' => 77, 'length' => 1100, 'width' => 700]]);
        $f = [];
        $p['totals']['sheets'] === 0 || $f[] = 'abriu chapa nova';
        $p['offcuts_used'] === [77] || $f[] = 'não usou o retalho 77';
        // retalho não tem refilo: a peça fica na origem
        [$p['sheets'][0]['placements'][0]['x'], $p['sheets'][0]['placements'][0]['y']] === [0, 0] || $f[] = 'peça fora da origem do retalho';

        return $f;
    },
    'corte_guilhotina_sequencia' => function () use ($sheet, $o) {
        $p = (new CuttingOptimizer)->optimize([['code' => 'A', 'length' => 1000, 'width' => 600, 'quantity' => 1]], $sheet, $o(['algorithm' => 'guillotine', 'allow_rotation' => false]));
        $c = $p['sheets'][0]['cuts'];
        $f = [];
        count($c) === 4 || $f[] = 'esperava 2 refilos + 2 cortes, veio '.count($c);
        // sem giro, peça de 1000 × 600 em (10,10): termina em x = 1010 e y = 610; o 1º corte atravessa toda a área útil, o 2º separa a peça
        $cuts = array_values(array_filter($c, fn ($x) => $x['kind'] === 'corte'));
        $pos = array_map(fn ($x) => [$x['dir'], $x['pos']], $cuts);
        in_array(['y', 610], $pos, true) || $f[] = 'falta corte em y = 610 '.json_encode($pos);
        in_array(['x', 1010], $pos, true) || $f[] = 'falta corte em x = 1010 '.json_encode($pos);
        $p['sheets'][0]['leftovers'] !== [] || $f[] = 'deveria sobrar retalho';

        return $f;
    },
    'corte_guarda_roupa_real' => function () use ($sheet, $o, $invariants) {
        $r = (new ParametricEngine)->build([['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580, 'bays' => 3]]]);
        $pieces = array_map(fn ($c) => ['code' => $c['code'], 'length' => $c['length_mm'], 'width' => $c['width_mm'], 'quantity' => $c['quantity'], 'grain' => $c['grain']],
            array_filter($r['components'], fn ($c) => $c['thickness_mm'] === 18));
        $f = [];
        foreach (['maxrects', 'guillotine'] as $a) {
            $p1 = (new CuttingOptimizer)->optimize(array_values($pieces), $sheet, $o(['algorithm' => $a]));
            $p2 = (new CuttingOptimizer)->optimize(array_values($pieces), $sheet, $o(['algorithm' => $a]));
            array_push($f, ...array_map(fn ($x) => "{$a}: {$x}", $invariants($p1, array_values($pieces))));
            $p1 === $p2 || $f[] = "{$a}: não determinístico";
            $p1['ok'] || $f[] = "{$a}: erros ".json_encode($p1['errors']);
            // área das peças de 18 mm do guarda-roupa ÷ área da chapa: limite inferior de chapas
            $need = (int) ceil(array_sum(array_map(fn ($x) => $x['length'] * $x['width'] * $x['quantity'], $pieces)) / (2730 * 1830));
            $p1['totals']['sheets'] >= $need || $f[] = "{$a}: menos chapas que o mínimo físico";
            $p1['totals']['sheets'] <= $need + 2 || $f[] = "{$a}: {$p1['totals']['sheets']} chapas, mínimo físico {$need} (aproveitamento ruim)";
        }

        return $f;
    },
];
