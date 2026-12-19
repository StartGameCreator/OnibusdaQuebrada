<?php

use App\Domains\Marcenaria\Engine\NarrativeInterpreter;

/** Casos da interpretação por regras. Cada caso devolve a lista de falhas (vazia = passou). */
$req = fn (array $r, string $key) => array_values(array_map(fn ($x) => $x['value'], array_filter($r['requirements'], fn ($x) => $x['key'] === $key)));

return [
    'narrativa_guarda_roupa_completa' => function () use ($req) {
        $r = (new NarrativeInterpreter)->interpret('Quero um guarda-roupa para o quarto com largura de 1,80 m, altura 2,40 m e profundidade de 58 cm, 3 portas, cabideiro e maleiro, branco em MDF.');
        $f = [];
        $req($r, 'furniture_type') === ['guarda_roupa'] || $f[] = 'tipo';
        $req($r, 'width') === [1800] || $f[] = 'largura '.json_encode($req($r, 'width'));
        $req($r, 'height') === [2400] || $f[] = 'altura '.json_encode($req($r, 'height'));
        $req($r, 'depth') === [580] || $f[] = 'profundidade '.json_encode($req($r, 'depth'));
        $req($r, 'doors') === [3] || $f[] = 'portas';
        in_array('cabideiro', $req($r, 'feature'), true) || $f[] = 'cabideiro';
        $req($r, 'material') === ['mdf'] || $f[] = 'material';
        in_array('branco', $req($r, 'finish'), true) || $f[] = 'cor';
        ($r['suggested_modules'][0]['template'] ?? null) === 'wardrobe' || $f[] = 'modelo sugerido';
        ($r['suggested_modules'][0]['params']['bays'] ?? null) === 3 || $f[] = 'vãos a partir das portas';
        ($r['suggested_modules'][0]['missing'] ?? ['x']) === [] || $f[] = 'não deveria faltar medida';
        foreach ($r['requirements'] as $x) {
            if ($x['unit'] === 'mm' && ! NarrativeInterpreter::numberAppearsIn($x['value'], 'largura de 1,80 m, altura 2,40 m e profundidade de 58 cm')) {
                $f[] = "medida {$x['value']} sem origem no texto";
            }
        }

        return $f;
    },
    'narrativa_sem_medidas_nao_inventa' => function () use ($req) {
        $r = (new NarrativeInterpreter)->interpret('Preciso de um armário aéreo para a cozinha com duas portas.');
        $f = [];
        $req($r, 'width') === [] || $f[] = 'inventou largura';
        $req($r, 'height') === [] || $f[] = 'inventou altura';
        ($r['suggested_modules'][0]['template'] ?? null) === 'wall_cabinet' || $f[] = 'modelo aéreo';
        ($r['suggested_modules'][0]['missing'] ?? []) === ['width', 'height', 'depth'] || $f[] = 'medidas faltantes';
        ($r['suggested_modules'][0]['params']['doors'] ?? null) === 2 || $f[] = 'duas portas';
        count(array_filter($r['questions'], fn ($q) => str_contains($q, 'largura'))) === 1 || $f[] = 'pergunta da largura';

        return $f;
    },
    'numero_sem_unidade_vira_pergunta' => function () use ($req) {
        $r = (new NarrativeInterpreter)->interpret('Estante de largura 180 para livros');
        $f = [];
        $req($r, 'width') === [] || $f[] = 'converteu número sem unidade';
        count(array_filter($r['questions'], fn ($q) => str_contains($q, 'centímetros ou metros'))) === 1 || $f[] = 'deveria perguntar a unidade';
        ($r['suggested_modules'][0]['template'] ?? null) === 'bookcase' || $f[] = 'estante';

        return $f;
    },
    'formato_axbxc_pede_confirmacao' => function () use ($req) {
        $r = (new NarrativeInterpreter)->interpret('Balcão de 80 x 72 x 56 cm com 2 portas');
        $f = [];
        $req($r, 'width') === [800] || $f[] = 'largura';
        $req($r, 'depth') === [560] || $f[] = 'profundidade';
        foreach ($r['requirements'] as $x) {
            if ($x['key'] === 'width' && ($x['confidence'] >= 0.7 || ! str_contains((string) $x['notes'], 'Confirme'))) {
                $f[] = 'ordem assumida precisa de confiança baixa e nota';
            }
        }

        return $f;
    },
    'trava_anti_invencao' => function () {
        $t = 'parede de 3,2 m e altura de 260 cm';
        $f = [];
        NarrativeInterpreter::numberAppearsIn(3200, $t) || $f[] = '3,2 m';
        NarrativeInterpreter::numberAppearsIn(2600, $t) || $f[] = '260 cm';
        NarrativeInterpreter::numberAppearsIn(600, $t) && $f[] = 'aceitou 600 inventado';
        NarrativeInterpreter::numberAppearsIn(580, $t) && $f[] = 'aceitou 580 inventado';

        return $f;
    },
];
