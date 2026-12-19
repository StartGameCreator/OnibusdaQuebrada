<?php

use App\Domains\Marcenaria\Engine\AssemblyPlanner;
use App\Domains\Marcenaria\Engine\Bom;
use App\Domains\Marcenaria\Engine\ParametricEngine;

$step = fn (array $plan, string $name, array $res) => (function () use ($plan, $name, $res) {
    foreach ($plan['steps'] as $s) {
        foreach ($s['component_codes'] as $c) {
            foreach ($res['components'] as $x) {
                if ($x['code'] === $c && $x['name'] === $name) {
                    return $s['number'];
                }
            }
        }
    }

    return null;
})();
$once = function (array $plan, array $res): array {
    $f = [];
    $seen = [];
    foreach ($plan['steps'] as $s) {
        foreach ($s['component_codes'] as $c) {
            isset($seen[$c]) && $f[] = "{$c} aparece em duas etapas";
            $seen[$c] = true;
        }
        foreach ($s['depends_on'] as $d) {
            $d < $s['number'] || $f[] = "etapa {$s['number']} depende de etapa posterior {$d}";
        }
    }
    foreach ($res['components'] as $c) {
        isset($seen[$c['code']]) || $f[] = "{$c['code']} {$c['name']} fora do manual";
    }

    return $f;
};

return [
    'manual_aereo_fundo_em_canal_antes_do_tampo' => function () use ($step, $once) {
        $r = (new ParametricEngine)->build([['template' => 'wall_cabinet', 'params' => ['width' => 800, 'height' => 700, 'depth' => 350, 'doors' => 2, 'shelves' => 1]]]);
        $p = (new AssemblyPlanner)->plan($r);
        $f = $once($p, $r);
        $step($p, 'Fundo', $r) < $step($p, 'Tampo', $r) || $f[] = 'fundo em canal precisa entrar antes do tampo';
        $step($p, 'Base', $r) < $step($p, 'Fundo', $r) || $f[] = 'base antes do fundo';
        $step($p, 'Porta', $r) > $step($p, 'Tampo', $r) || $f[] = 'portas depois da caixa';
        // minifix: base (2 por lado × 2) na etapa da base; tampo (4) na etapa do tampo — total 8 como no motor
        $mf = 0;
        foreach ($p['steps'] as $s) {
            foreach ($s['hardware'] as $h) {
                $h['key'] === 'minifix' && $mf += $h['quantity'];
            }
        }
        $mf === 8 || $f[] = "minifix no manual {$mf} ≠ 8";
        $p['safety'] !== [] || $f[] = 'aéreo precisa de aviso de fixação';

        return $f;
    },
    'manual_balcao_fundo_pregado_depois_da_caixa' => function () use ($step, $once) {
        $r = (new ParametricEngine)->build([['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]]]);
        $p = (new AssemblyPlanner)->plan($r);
        $f = $once($p, $r);
        $step($p, 'Fundo', $r) > $step($p, 'Travessa dianteira', $r) || $f[] = 'fundo pregado depois de fechar a caixa (esquadro)';
        $feet = array_values(array_filter($p['steps'], fn ($s) => $s['key'] === 'feet'));
        ($feet[0]['hardware'][0]['quantity'] ?? 0) === 4 || $f[] = 'etapa dos pés com 4 pés';

        return $f;
    },
    'manual_guarda_roupa_divisorias_antes_do_tampo' => function () use ($step, $once) {
        $r = (new ParametricEngine)->build([['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580, 'bays' => 3]]]);
        $p = (new AssemblyPlanner)->plan($r);
        $f = $once($p, $r);
        $step($p, 'Divisória', $r) < $step($p, 'Tampo', $r) || $f[] = 'divisórias antes do tampo';
        $step($p, 'Fundo', $r) < $step($p, 'Tampo', $r) || $f[] = 'fundo em canal antes do tampo';

        return $f;
    },
    'manual_cozinha_dois_modulos_une' => function () use ($once) {
        $r = (new ParametricEngine)->build([
            ['template' => 'base_cabinet', 'params' => ['width' => 400, 'height' => 720, 'depth' => 560, 'doors' => 0, 'drawers' => 3, 'shelves' => 0]],
            ['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560]],
        ]);
        $p = (new AssemblyPlanner)->plan($r);
        $f = $once($p, $r);
        end($p['steps'])['key'] === 'join' || $f[] = 'última etapa une os módulos';
        $slides = 0;
        foreach ($p['steps'] as $s) {
            foreach ($s['hardware'] as $h) {
                if ($h['key'] === 'corredica_telescopica') {
                    $s['key'] === 'drawer_fronts' || $f[] = 'corrediça fora da etapa das frentes';
                    $slides += $h['quantity'];
                }
            }
        }
        $slides === 3 || $f[] = "3 pares de corrediça, veio {$slides}";

        return $f;
    },
    'bom_balcao_contas' => function () {
        $r = (new ParametricEngine)->build([['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]]]);
        $b = (new Bom)->build($r,
            [['material' => ['name' => 'MDF 18', 'price_sheet_cents' => 30000], 'sheets' => 1, 'sheet_area_mm2' => 5_087_500],
                ['material' => ['name' => 'HDF 6', 'price_m2_cents' => 2000], 'sheets' => 1, 'sheet_area_mm2' => 5_087_500]],
            ['0.45' => ['name' => 'Fita 0,45', 'price_m_cents' => 120]], ['dobradica_35' => ['price_cents' => 450]]);
        $f = [];
        $by = fn ($n) => array_values(array_filter($b['lines'], fn ($l) => $l['name'] === $n))[0] ?? null;
        // fita 0,45: 3,73 m + 10% = 4,103 → 4,11 m × R$ 1,20 = 493,2 → 494 centavos
        ($by('Fita 0,45')['quantity'] ?? null) === 4.11 || $f[] = 'metros de fita '.json_encode($by('Fita 0,45'));
        ($by('Fita 0,45')['total_cents'] ?? null) === 494 || $f[] = 'custo da fita';
        // HDF por m²: 5,0875 m² × R$ 20,00 = 101,75 → 10175 centavos
        ($by('HDF 6')['total_cents'] ?? null) === 10175 || $f[] = 'HDF por m² '.json_encode($by('HDF 6'));
        $hinge = array_values(array_filter($b['lines'], fn ($l) => ($l['key'] ?? '') === 'dobradica_35'))[0];
        $hinge['total_cents'] === 1800 || $f[] = 'dobradiças 4 × 450';
        $b['known_total_cents'] === 30000 + 10175 + 494 + 1800 || $f[] = 'total conhecido '.$b['known_total_cents'];
        ! $b['complete'] && in_array('Fita de borda 1 mm', $b['missing_prices'], true) || $f[] = 'deveria listar a fita de 1 mm sem preço '.json_encode($b['missing_prices']);

        return $f;
    },
];
