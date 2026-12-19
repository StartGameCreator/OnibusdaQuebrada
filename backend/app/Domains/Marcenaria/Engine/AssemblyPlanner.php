<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Manual de montagem a partir do grafo de ligações do motor (ADR-065). PHP puro e determinístico.
 * Ordem por módulo: laterais + base → divisórias → fundo em canal → tampo/travessas → rodapé → fundo pregado
 * (conferir esquadro) → pés/suportes → prateleiras → gavetas → portas → puxadores → fixação e acessórios.
 * O fundo em canal entra ANTES do tampo (senão não encaixa); divisórias também antes do tampo.
 */
final class AssemblyPlanner
{
    private const TOOLS = [
        'minifix' => ['Chave Phillips', 'Furadeira com brocas de 15 mm (tambor do minifix) e 8 mm, se a furação não veio pronta'],
        'cavilha' => ['Cola branca', 'Martelo de borracha'],
        'dobradica' => ['Furadeira com broca Forstner de 35 mm (caneco), se não veio furado', 'Chave Phillips'],
        'corredica' => ['Chave Phillips', 'Trena ou gabarito de corrediça'],
        'suporte' => ['Furadeira com broca de 5 mm, se a furação não veio pronta'],
        'parafuso' => ['Parafusadeira'],
        'encaixe' => [],
    ];

    /** Ferragens do módulo que não são ligações entre peças: etapa em que entram. */
    private const MODULE_HW = ['pe_nivelador' => 'feet', 'suporte_aereo' => 'fixing', 'tubo_cabideiro' => 'fixing', 'suporte_cabideiro' => 'fixing', 'puxador' => 'handles'];

    public function plan(array $result): array
    {
        if (! ($result['ok'] ?? false)) {
            return ['ok' => false, 'steps' => [], 'errors' => [['code' => 'not_generated', 'message' => 'Gere o projeto sem erros antes do manual.']]];
        }
        $byCode = [];
        foreach ($result['components'] as $c) {
            $byCode[$c['code']] = $c;
        }
        $hwName = [];
        foreach ($result['hardware'] as $h) {
            $hwName[$h['key']] ??= Hardware::name($h['key']);
        }
        $steps = [];
        $n = 0;
        $warnings = $result['warnings'] ?? [];
        foreach ($result['modules'] as $m) {
            $idx = $m['index'];
            $comps = array_values(array_filter($result['components'], fn ($c) => $c['module'] === $idx));
            $codes = fn (array $roles) => array_values(array_map(fn ($c) => $c['code'], array_filter($comps, fn ($c) => in_array($c['role'], $roles, true))));
            $joints = array_values(array_filter($result['joints'], fn ($j) => ($byCode[$j['a']]['module'] ?? 0) === $idx));
            $groove = (bool) array_filter($joints, fn ($j) => $j['joint'] === 'encaixe');
            $back = $codes(['back']);
            $label = $m['label'];

            $phases = [
                ['carcass', 'Fixar a base nas laterais', $codes(['side', 'base']), 'Deite uma lateral com a face interna para cima, encaixe as cavilhas com cola e aperte os minifix da base. Repita com a outra lateral.'],
                ['dividers', 'Fixar as divisórias', $codes(['divider']), 'Posicione cada divisória sobre a base na marcação e aperte os minifix por baixo.'],
                ['back_groove', 'Encaixar o fundo nos canais', $groove ? $back : [], 'Deslize o fundo pelos canais das laterais e da base antes de fechar o tampo.'],
                ['top', 'Fechar com o tampo e as travessas', $codes(['top', 'rail']), 'Encaixe o tampo (ou as travessas) por cima, prendendo também o topo das divisórias. Aperte os minifix.'],
                ['kick', 'Fixar o rodapé', $codes(['kick']), 'Prenda o rodapé recuado sob a base.'],
                ['back_overlay', 'Pregar o fundo e conferir o esquadro', $groove ? [] : $back, 'Com a caixa de frente para baixo, meça as duas diagonais: precisam ser iguais. Só então parafuse o fundo, começando pelos cantos.'],
                ['feet', 'Instalar pés', [], 'Parafuse os pés niveladores sob a base, perto dos cantos.'],
                ['shelves', 'Colocar as prateleiras', $codes(['shelf']), 'Encaixe os suportes na altura desejada e apoie as prateleiras.'],
                ['drawer_boxes', 'Montar as caixas das gavetas', $codes(['drawer_side', 'drawer_back', 'drawer_bottom']), 'Parafuse as laterais nas contrafrentes, confira o esquadro e parafuse o fundo por baixo.'],
                ['drawer_fronts', 'Instalar corrediças e frentes das gavetas', $codes(['drawer_front']), 'Fixe as corrediças nas laterais da caixa do móvel e nas gavetas, encaixe e parafuse as frentes alinhando as folgas.'],
                ['doors', 'Instalar e regular as portas', $codes(['door']), 'Parafuse as dobradiças nas portas, encaixe nas bases das laterais e regule altura, profundidade e folga (3 mm).'],
                ['handles', 'Instalar puxadores', [], 'Marque com gabarito e fixe os puxadores.'],
                ['fixing', 'Fixação e acessórios', [], 'Fixe na parede conforme a visita técnica e instale cabideiros e suportes.'],
            ];
            $installedAt = [];
            $prev = null;
            foreach ($phases as [$key, $title, $list, $desc]) {
                $mhw = [];
                foreach ($result['module_hardware'][$idx] ?? [] as $hk => $q) {
                    if ((self::MODULE_HW[$hk] ?? null) === $key) {
                        $mhw[$hk] = ($mhw[$hk] ?? 0) + $q;
                    }
                }
                if (! $list && ! $mhw) {
                    continue;
                }
                $n++;
                foreach ($list as $code) {
                    $installedAt[$code] = $n;
                }
                // ligações executadas nesta etapa: as que têm uma peça desta etapa e a outra já instalada
                $hw = $mhw;
                $tools = [];
                foreach ($joints as $j) {
                    $sa = $installedAt[$j['a']] ?? null;
                    $sb = $installedAt[$j['b']] ?? null;
                    if ($j['joint'] === 'corredica') {
                        // corrediça vai na etapa das frentes, com as caixas já montadas
                        if ($key !== 'drawer_fronts' || $sa === null || $sb === null) {
                            continue;
                        }
                    } elseif ($sa === null || $sb === null || max($sa, $sb) !== $n) {
                        continue;
                    }
                    if ($j['hardware']) {
                        $hw[$j['hardware']] = ($hw[$j['hardware']] ?? 0) + $j['quantity'];
                    }
                    foreach (self::TOOLS[$j['joint']] ?? [] as $t) {
                        $tools[$t] = true;
                    }
                }
                if ($key === 'back_overlay') {
                    $tools['Trena (diagonais)'] = true;
                    $tools['Parafusadeira'] = true;
                }
                if (in_array($key, ['feet', 'handles', 'fixing'], true)) {
                    $tools['Parafusadeira'] = true;
                }
                if ($key === 'fixing') {
                    $tools['Furadeira com broca para a parede'] = true;
                    $tools['Nível'] = true;
                }
                ksort($hw);
                $steps[] = ['number' => $n, 'module' => $idx, 'module_label' => $label, 'key' => $key, 'title' => $title, 'description' => $desc,
                    'component_codes' => $list,
                    'hardware' => array_map(fn ($k, $q) => ['key' => $k, 'name' => $hwName[$k] ?? Hardware::name($k), 'quantity' => $q], array_keys($hw), $hw),
                    'tools' => array_keys($tools), 'depends_on' => $prev ? [$prev] : []];
                $prev = $n;
            }
            foreach ($comps as $c) {
                if (! isset($installedAt[$c['code']])) {
                    $steps[] = ['number' => ++$n, 'module' => $idx, 'module_label' => $label, 'key' => 'other', 'title' => 'Instalar demais peças', 'description' => 'Peças sem etapa padrão: siga o projeto.',
                        'component_codes' => [$c['code']], 'hardware' => [], 'tools' => [], 'depends_on' => $prev ? [$prev] : []];
                    $prev = $n;
                }
            }
        }
        if (count($result['modules']) > 1) {
            $n++;
            $steps[] = ['number' => $n, 'module' => 0, 'module_label' => 'Conjunto', 'key' => 'join', 'title' => 'Unir e nivelar os módulos',
                'description' => 'Posicione os módulos na ordem do projeto, nivele pelos pés e una as laterais vizinhas com parafusos de união (quantidade a definir pelo montador).',
                'component_codes' => [], 'hardware' => [], 'tools' => ['Nível', 'Grampo sargento', 'Parafusadeira'], 'depends_on' => array_values(array_unique(array_map(fn ($s) => $s['number'], array_filter($steps, fn ($s) => $s['number'] < $n))))];
        }
        $safety = array_values(array_map(fn ($w) => $w['message'], array_filter($warnings, fn ($w) => in_array($w['code'], ['anti_tip', 'wall_fixing'], true))));

        return ['ok' => true, 'steps' => $steps, 'safety' => array_values(array_unique($safety)), 'errors' => []];
    }
}
