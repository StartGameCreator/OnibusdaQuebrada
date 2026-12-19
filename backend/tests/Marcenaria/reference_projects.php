<?php

/**
 * Projetos de referência do motor paramétrico (ADR-064). Os valores esperados foram calculados à mão a partir das
 * regras padrão (Rules::DEFAULTS), ANTES de rodar o motor — o teste confere o motor contra a conta, não contra ele mesmo.
 *
 * Expectativas:
 *   ['part', módulo, nome, comprimento, largura, espessura, quantidade]
 *   ['hw', chave, quantidade total]           ['joint', tipo, quantidade total]
 *   ['pieces', n]  ['area', 'uso_espessura', m²]  ['edge', '0.45'|'1.00', m]
 *   ['overall', largura, altura, profundidade]
 *   ['ok'] | ['error', código] | ['warning', código] | ['no_warning', código]
 */
return [
    'balcao_pia_800' => [
        'about' => 'Balcão de pia 800 × 720 × 560, pés de 100, 2 portas, 1 prateleira, fundo pregado 6 mm',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]]],
        'expect' => [
            ['ok'],
            // profundidade das peças = 560 − 6 (fundo pregado) = 554; vão interno = 800 − 2×18 = 764
            ['part', 1, 'Lateral', 720, 554, 18, 2],
            ['part', 1, 'Base', 764, 554, 18, 1],
            ['part', 1, 'Travessa dianteira', 764, 100, 18, 1],
            ['part', 1, 'Travessa traseira', 764, 100, 18, 1],
            ['part', 1, 'Fundo', 796, 716, 6, 1],          // (800 − 2×2) × (720 − 2×2)
            ['part', 1, 'Porta', 717, 397, 18, 2],         // (800 − 2×3)/2 = 397; 720 − 3 = 717
            ['part', 1, 'Prateleira', 762, 534, 18, 1],    // 764 − 2; 554 − 20
            ['hw', 'dobradica_35', 4], ['hw', 'puxador', 2], ['hw', 'pe_nivelador', 4],
            ['hw', 'minifix', 14], ['hw', 'cavilha_8x30', 14], // base 3×2 + travessas 2×2×2
            ['hw', 'suporte_prateleira', 4], ['hw', 'parafuso_35x14', 21], // ⌈2 × (796 + 716) / 150⌉
            ['pieces', 9],
            ['area', 'carcass_18', 1.781], ['area', 'front_18', 0.569], ['area', 'back_6', 0.570],
            ['edge', '0.45', 3.73], ['edge', '1.00', 4.46],
            ['overall', 800, 820, 578],
        ],
    ],
    'aereo_800' => [
        'about' => 'Aéreo 800 × 700 × 350, fundo em canal, 2 portas, 1 prateleira',
        'modules' => [['template' => 'wall_cabinet', 'params' => ['width' => 800, 'height' => 700, 'depth' => 350, 'doors' => 2, 'shelves' => 1]]],
        'expect' => [
            ['ok'],
            ['part', 1, 'Lateral', 700, 350, 18, 2],
            ['part', 1, 'Base', 764, 350, 18, 1],
            ['part', 1, 'Tampo', 764, 350, 18, 1],
            ['part', 1, 'Fundo', 778, 678, 6, 1],          // 764 + 2×(8−1); (700 − 36) + 14
            ['part', 1, 'Prateleira', 762, 314, 18, 1],    // 350 − 10 − 6 − 20
            ['part', 1, 'Porta', 697, 397, 18, 2],
            ['hw', 'dobradica_35', 4], ['hw', 'minifix', 8], ['hw', 'suporte_aereo', 1],
            ['joint', 'encaixe', 3],
            ['edge', '0.45', 3.69],
            ['warning', 'wall_fixing'],
        ],
    ],
    'guarda_roupa_3_vaos' => [
        'about' => 'Guarda-roupa 1800 × 2400 × 580, 3 vãos, 3 portas, cabideiro no 1º vão, 4 prateleiras nos outros, rodapé 70',
        'modules' => [['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580, 'bays' => 3, 'doors_per_bay' => 1, 'shelves_per_bay' => 4, 'rail_bays' => 1, 'plinth_height' => 70]]],
        'expect' => [
            ['ok'],
            ['part', 1, 'Lateral', 2400, 580, 18, 2],
            ['part', 1, 'Base', 1764, 580, 18, 1],
            ['part', 1, 'Tampo', 1764, 580, 18, 1],
            ['part', 1, 'Rodapé', 1764, 70, 18, 1],
            ['part', 1, 'Fundo', 2308, 1778, 6, 1],        // (2400 − 70 − 36) + 14; 1764 + 14
            ['part', 1, 'Divisória', 2294, 564, 18, 2],    // 2400 − 70 − 36; 580 − 10 − 6
            ['part', 1, 'Prateleira (maleiro)', 574, 544, 18, 1], // vão (1764 − 36)/3 = 576 − 2; 580 − 16 − 20
            ['part', 1, 'Prateleira', 574, 544, 18, 8],
            ['part', 1, 'Porta', 2327, 597, 18, 3],        // (1800 − 9)/3; 2400 − 70 − 3
            ['hw', 'dobradica_35', 15], ['hw', 'minifix', 28], ['hw', 'suporte_prateleira', 36],
            ['hw', 'tubo_cabideiro', 1], ['hw', 'suporte_cabideiro', 2],
            ['pieces', 20],
            ['warning', 'anti_tip'], ['no_warning', 'door_wide'], ['no_warning', 'part_bigger_than_sheet'],
        ],
    ],
    'gaveteiro_400' => [
        'about' => 'Gaveteiro 400 × 720 × 560 com 3 gavetas iguais',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 400, 'height' => 720, 'depth' => 560, 'doors' => 0, 'drawers' => 3, 'shelves' => 0]]],
        'expect' => [
            ['ok'],
            ['part', 1, 'Frente de gaveta', 397, 237, 18, 3],    // (720 − 3×3)/3 = 237; 400 − 3
            ['part', 1, 'Lateral de gaveta', 500, 197, 15, 6],   // corrediça 500 (554 − 10 = 544); 237 − 40
            ['part', 1, 'Contrafrente de gaveta', 308, 197, 15, 6], // 364 − 2×13 = 338 − 2×15
            ['part', 1, 'Fundo de gaveta', 500, 338, 6, 3],
            ['hw', 'corredica_telescopica', 3], ['hw', 'parafuso_4x40', 36], ['hw', 'parafuso_35x14', 51], ['hw', 'puxador', 3],
        ],
    ],
    'cozinha_dois_modulos' => [
        'about' => 'Gaveteiro 400 + balcão de pia 800 lado a lado',
        'modules' => [
            ['template' => 'base_cabinet', 'label' => 'Gaveteiro', 'params' => ['width' => 400, 'height' => 720, 'depth' => 560, 'doors' => 0, 'drawers' => 3, 'shelves' => 0]],
            ['template' => 'base_cabinet', 'label' => 'Pia', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 1]],
        ],
        'expect' => [
            ['ok'],
            ['part', 2, 'Porta', 717, 397, 18, 2],
            ['part', 2, 'Lateral', 720, 554, 18, 2],
            ['hw', 'pe_nivelador', 8],
            ['overall', 1200, 820, 578],
        ],
    ],
    'estante_vao_largo' => [
        'about' => 'Estante 1000 × 1800 × 300, uma coluna: prateleira de 962 mm passa do vão recomendado',
        'modules' => [['template' => 'bookcase', 'params' => ['width' => 1000, 'height' => 1800, 'depth' => 300, 'columns' => 1, 'shelves_per_column' => 4]]],
        'expect' => [['ok'], ['part', 1, 'Prateleira', 962, 274, 18, 4], ['warning', 'shelf_span'], ['warning', 'anti_tip']],
    ],
    'sem_profundidade' => [
        'about' => 'Medida faltando: o motor não inventa',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720]]],
        'expect' => [['error', 'missing_dimension'], ['pieces', 0]],
    ],
    'fora_do_limite' => [
        'about' => 'Largura abaixo do mínimo do modelo',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 100, 'height' => 720, 'depth' => 560]]],
        'expect' => [['error', 'param_out_of_range']],
    ],
    'modelo_desconhecido' => [
        'about' => 'Modelo inexistente',
        'modules' => [['template' => 'nave_espacial', 'params' => []]],
        'expect' => [['error', 'template_unknown']],
    ],
    'gaveta_baixa' => [
        'about' => 'Caixa de 300 com 3 gavetas: caixa da gaveta fica com 57 mm',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 600, 'height' => 300, 'depth' => 560, 'doors' => 0, 'drawers' => 3, 'shelves' => 0]]],
        'expect' => [['error', 'drawer_too_low']],
    ],
    'porta_larga' => [
        'about' => 'Balcão de 1200 com uma porta só',
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 1200, 'height' => 720, 'depth' => 560, 'doors' => 1, 'shelves' => 0]]],
        'expect' => [['ok'], ['part', 1, 'Porta', 1197, 717, 18, 1], ['warning', 'door_wide']],
    ],
    'regra_chapa_15' => [
        'about' => 'Marcenaria que usa caixa de 15 mm',
        'rules' => ['carcass_t' => 15],
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560, 'doors' => 2, 'shelves' => 0]]],
        'expect' => [['ok'], ['part', 1, 'Base', 770, 554, 15, 1], ['part', 1, 'Lateral', 720, 554, 15, 2]],
    ],
    'regra_invalida' => [
        'about' => 'Regra fora do intervalo',
        'rules' => ['carcass_t' => 40],
        'modules' => [['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560]]],
        'expect' => [['error', 'rule_out_of_range']],
    ],
    'veio_porta_deitada' => [
        'about' => 'Aéreo 800 × 300 com 1 porta: sem veio a peça é normalizada; com veio o comprimento segue a altura',
        'modules' => [['template' => 'wall_cabinet', 'params' => ['width' => 800, 'height' => 300, 'depth' => 350, 'doors' => 1, 'shelves' => 0]]],
        'expect' => [['ok'], ['part', 1, 'Porta', 797, 297, 18, 1]],
    ],
    'veio_porta_deitada_com_veio' => [
        'about' => 'Mesmo aéreo com padrão amadeirado (veio na vertical)',
        'rules' => ['grain' => 1],
        'modules' => [['template' => 'wall_cabinet', 'params' => ['width' => 800, 'height' => 300, 'depth' => 350, 'doors' => 1, 'shelves' => 0]]],
        'expect' => [['ok'], ['part', 1, 'Porta', 297, 797, 18, 1]],
    ],
];
