<?php

use App\Domains\Marcenaria\Engine\AssistantRouter as R;

/** Assistente (ADR-082): as perguntas da seção 32 do PROMPT MASTER, roteadas à mão. Hoje = sexta 18/12/2026. */
return [
    'perguntas_do_prompt_master' => function () {
        $f = [];
        $cases = [
            'Quanto faturei neste mês?' => 'revenue',
            'Qual projeto apresentou maior lucro?' => 'top_profit_projects',
            'Quantas chapas preciso comprar?' => 'sheets_to_buy',
            'Quais projetos estão atrasados?' => 'late_projects',
            'Quais clientes possuem parcelas vencidas?' => 'overdue_customers',
            'Qual vendedor possui melhor desempenho?' => 'top_sellers',
            'Quais ferragens estão acabando?' => 'low_stock',
            'Quanto economizei reaproveitando sobras?' => 'offcut_savings',
            'Qual foi o custo real deste guarda-roupa?' => 'project_cost',
            'Qual máquina precisa de manutenção?' => 'machine_maintenance',
            'Quais orçamentos ainda não foram aprovados?' => 'pending_quotes',
            'clientes com parcela atrasada' => 'overdue_customers',
            'tem entrega agendada amanhã?' => 'upcoming_deliveries',
            'quantos chamados de assistência estão abertos' => 'open_tickets',
        ];
        foreach ($cases as $q => $tool) {
            $r = R::route($q);
            $r['tool'] === $tool || $f[] = "\"{$q}\" → {$tool}, veio ".json_encode($r);
        }
        R::route('bom dia, tudo bem?')['tool'] === null || $f[] = 'saudação não vira ferramenta';
        R::route('Qual foi o custo real deste guarda-roupa da Carla?')['search'] === 'guarda-roupa carla' || $f[] = 'termo de busca: '.R::route('Qual foi o custo real deste guarda-roupa da Carla?')['search'];

        return $f;
    },
    'periodos' => function () {
        $f = [];
        $t = '2026-12-18';
        $p = fn (string $q) => [R::period($q, $t)['from'], R::period($q, $t)['to']];
        $p('quanto faturei?') === ['2026-12-01', '2026-12-18'] || $f[] = 'padrão = este mês até hoje';
        $p('faturamento de hoje') === ['2026-12-18', '2026-12-18'] || $f[] = 'hoje';
        $p('vendas de ontem') === ['2026-12-17', '2026-12-17'] || $f[] = 'ontem';
        $p('vendas desta semana') === ['2026-12-14', '2026-12-18'] || $f[] = 'esta semana (seg 14)';
        $p('vendas da semana passada') === ['2026-12-07', '2026-12-13'] || $f[] = 'semana passada: '.json_encode($p('vendas da semana passada'));
        $p('quanto faturei no mês passado') === ['2026-11-01', '2026-11-30'] || $f[] = 'mês passado';
        $p('faturamento deste ano') === ['2026-01-01', '2026-12-18'] || $f[] = 'este ano';
        $p('faturamento do ano passado') === ['2025-01-01', '2025-12-31'] || $f[] = 'ano passado';
        $p('vendas em março') === ['2026-03-01', '2026-03-31'] || $f[] = 'março deste ano';
        $p('vendas de dezembro') === ['2026-12-01', '2026-12-18'] || $f[] = 'mês corrente corta em hoje';
        $p('vendas de março de 2025') === ['2025-03-01', '2025-03-31'] || $f[] = 'mês com ano';
        $p('últimos 30 dias') === ['2026-11-19', '2026-12-18'] || $f[] = 'últimos 30 dias';
        R::money(1234567) === 'R$ 12.345,67' || $f[] = 'dinheiro';
        R::money(null) === 'não calculado' || $f[] = 'sem valor';

        return $f;
    },
    'travas_da_resposta_da_ia' => function () {
        $f = [];
        $t = '2026-12-18';
        R::sanitizeAi(['tool' => 'DROP TABLE mc_orders'], 'x', $t)['tool'] === null || $f[] = 'ferramenta fora da lista vira nenhuma';
        R::sanitizeAi(['tool' => 'none'], 'x', $t)['tool'] === null || $f[] = 'none';
        $a = R::sanitizeAi(['tool' => 'revenue', 'from' => '2026-11-01', 'to' => '2026-11-30'], 'mês passado', $t);
        [$a['from'], $a['to']] === ['2026-11-01', '2026-11-30'] || $f[] = 'datas válidas passam';
        $b = R::sanitizeAi(['tool' => 'revenue', 'from' => '2027-01-01', 'to' => '2027-02-01'], 'faturamento', $t);
        [$b['from'], $b['to']] === ['2026-12-01', '2026-12-18'] || $f[] = 'data no futuro volta ao período pelas regras';
        $c = R::sanitizeAi(['tool' => 'revenue', 'from' => '2026-12-10', 'to' => '2026-12-01'], 'faturamento', $t);
        $c['from'] === '2026-12-01' || $f[] = 'início depois do fim é descartado';
        R::sanitizeAi(['tool' => 'revenue', 'from' => '2019-01-01', 'to' => '2019-02-01'], 'x', $t)['from'] === '2026-12-01' || $f[] = 'mais de 5 anos é descartado';
        R::sanitizeAi(['tool' => 'project_cost', 'search' => "guarda'; --roupa"], 'x', $t)['search'] === 'guarda --roupa' || $f[] = 'busca só letras, números, espaço e hífen: '.R::sanitizeAi(['tool' => 'project_cost', 'search' => "guarda'; --roupa"], 'x', $t)['search'];
        R::sanitizeAi(['tool' => 'revenue', 'search' => 'x'], 'x', $t)['search'] === null || $f[] = 'busca só para custo de projeto';

        return $f;
    },
];
