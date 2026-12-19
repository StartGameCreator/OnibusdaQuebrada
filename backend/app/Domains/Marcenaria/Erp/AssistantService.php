<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\AI\Models\AiCredential;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Engine\AssistantRouter as R;
use App\Domains\Marcenaria\Engine\Redactor;
use App\Domains\Marcenaria\Models\AiRequestLog;
use App\Domains\Marcenaria\Models\AssistantLog;
use App\Domains\Marcenaria\Models\Delivery;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Quote;
use App\Domains\Marcenaria\Models\ServiceTicket;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Integrations\Gemini\GeminiClient;
use App\Integrations\Gemini\GeminiException;
use Throwable;

/**
 * Assistente do ERP (ADR-082, seção 32). A pergunta vira UMA ferramenta da lista fechada (`AssistantRouter::TOOLS`) —
 * por regras ou, se a pessoa ligou o Gemini, pela IA, que só pode escolher o nome da ferramenta, o período e um termo de
 * busca (esquema JSON fechado, validado aqui). A ferramenta lê os dados pelos serviços do sistema, com a permissão de quem
 * pergunta; os números e o texto da resposta saem do servidor, nunca do modelo. Não há SQL vindo da IA, nem escrita:
 * nenhuma ferramenta altera preço, paga, apaga ou emite documento. Toda pergunta fica registrada (`mc_assistant_logs`).
 */
class AssistantService
{
    /** ferramenta => permissões aceitas (qualquer uma) */
    private const PERMS = [
        'revenue' => ['dashboard.view', 'finance.view'], 'top_profit_projects' => ['costs.view'], 'sheets_to_buy' => ['production.view', 'purchasing.manage'],
        'late_projects' => ['production.view'], 'overdue_customers' => ['finance.view'], 'top_sellers' => ['dashboard.view', 'finance.view'],
        'low_stock' => ['production.view', 'purchasing.manage'], 'offcut_savings' => ['production.view'], 'project_cost' => ['costs.view'],
        'machine_maintenance' => ['production.view'], 'pending_quotes' => ['quotes.manage'], 'open_tickets' => ['service.view'], 'upcoming_deliveries' => ['logistics.view', 'logistics.execute'],
    ];

    public const EXAMPLES = ['Quanto faturei neste mês?', 'Qual projeto deu mais lucro no mês passado?', 'Quantas chapas preciso comprar?', 'Quais projetos estão atrasados?',
        'Quais clientes têm parcelas vencidas?', 'Qual vendedor teve melhor desempenho este ano?', 'Quais ferragens estão acabando?', 'Quanto economizei reaproveitando sobras?',
        'Qual foi o custo real do guarda-roupa da Carla?', 'Qual máquina precisa de manutenção?', 'Quais orçamentos ainda não foram aprovados?', 'Tem entrega agendada esta semana?'];

    private const SYSTEM = <<<'TXT'
Você classifica perguntas de um marceneiro sobre o sistema de gestão dele. Escolha UMA ferramenta da lista (ou "none" se nenhuma serve),
o período citado (datas AAAA-MM-DD; se não houver período, deixe vazio) e, só para "project_cost", o nome do projeto ou cliente.
Nunca responda a pergunta nem invente números: o sistema responde com os dados reais.
TXT;

    public function available(WorkshopMember $m): array
    {
        return array_values(array_map(fn ($k) => ['tool' => $k, 'label' => R::TOOLS[$k][0]], array_filter(array_keys(R::TOOLS), fn ($k) => $this->allowed($m, $k))));
    }

    private function allowed(WorkshopMember $m, string $tool): bool
    {
        foreach (self::PERMS[$tool] as $p) {
            if ($m->can($p)) {
                return true;
            }
        }

        return false;
    }

    public function ask(WorkshopMember $m, User $u, string $question, string $mode): array
    {
        $safe = Redactor::redact(mb_substr(trim($question), 0, 500))['text'];
        $log = ['workshop_id' => $m->workshop_id, 'user_id' => $m->user_id, 'question' => mb_substr($safe, 0, 500), 'mode' => $mode, 'created_at' => now()];
        $today = today()->toDateString();
        try {
            if ($mode === 'ai') {
                $pick = app(ChargeService::class)->run('erp_assistant_ai', $m->workshop, $u, null, fn () => $this->viaAi($m, $u, $safe, $today));
            } else {
                $r = R::route($safe);
                $p = R::period($safe, $today);
                $pick = ['tool' => $r['tool'], 'from' => $p['from'], 'to' => $p['to'], 'label' => $p['label'], 'search' => $r['search']];
            }
        } catch (GeminiException $e) {
            AssistantLog::create($log + ['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        }
        if (! $pick['tool']) {
            AssistantLog::create($log + ['status' => 'no_tool']);

            return ['tool' => null, 'answer' => 'Não entendi a pergunta. Experimente uma destas:', 'examples' => self::EXAMPLES, 'mode' => $mode];
        }
        $args = ['from' => $pick['from'], 'to' => $pick['to'], 'search' => $pick['search']];
        if (! $this->allowed($m, $pick['tool'])) {
            AssistantLog::create($log + ['tool' => $pick['tool'], 'args' => $args, 'status' => 'forbidden']);

            return ['tool' => $pick['tool'], 'tool_label' => R::TOOLS[$pick['tool']][0], 'answer' => 'Seu acesso não inclui essa informação. Peça à gestão da marcenaria.', 'mode' => $mode];
        }
        try {
            $res = $this->run($m, $pick['tool'], $pick['from'], $pick['to'], $pick['label'] ?? null, $pick['search']);
        } catch (TrackingException $e) {
            AssistantLog::create($log + ['tool' => $pick['tool'], 'args' => $args, 'status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e;
        }
        AssistantLog::create($log + ['tool' => $pick['tool'], 'args' => $args, 'status' => 'ok']);

        return ['tool' => $pick['tool'], 'tool_label' => R::TOOLS[$pick['tool']][0], 'period' => R::TOOLS[$pick['tool']][1] ? ['from' => $pick['from'], 'to' => $pick['to']] : null, 'mode' => $mode] + $res;
    }

    /** IA escolhe ferramenta/período/termo num esquema fechado; o servidor valida tudo antes de usar. */
    private function viaAi(WorkshopMember $m, User $u, string $safe, string $today): array
    {
        $cred = AiCredential::where('user_id', $u->id)->first() ?? throw new GeminiException('Conecte o Gemini na área de IA da Daquebrada para usar o assistente com IA. O modo por regras funciona sem isso.', 409, 'gemini_not_connected');
        $limit = (int) config('services.gemini.daily_limit');
        if (AiRequestLog::where('user_id', $u->id)->where('created_at', '>=', now()->startOfDay())->where('status', 'ok')->count() >= $limit) {
            throw new GeminiException("Você atingiu o limite de {$limit} pedidos de IA hoje.", 429, 'daily_limit');
        }
        $tools = array_keys(R::TOOLS);
        $schema = ['type' => 'OBJECT', 'properties' => ['tool' => ['type' => 'STRING', 'enum' => [...$tools, 'none']], 'from' => ['type' => 'STRING', 'nullable' => true],
            'to' => ['type' => 'STRING', 'nullable' => true], 'search' => ['type' => 'STRING', 'nullable' => true]], 'required' => ['tool']];
        $list = implode("\n", array_map(fn ($k) => "- {$k}: ".R::TOOLS[$k][0], $tools));
        $log = ['user_id' => $u->id, 'workshop_id' => $m->workshop_id, 'purpose' => 'erp_assistant', 'provider' => 'gemini', 'model' => (string) config('services.gemini.model')];
        try {
            $out = app(GeminiClient::class)->generate($cred, ['system' => self::SYSTEM, 'prompt' => "Hoje é {$today}.\nFerramentas:\n{$list}\n\nPergunta:\n\"\"\"\n{$safe}\n\"\"\"", 'json_schema' => $schema]);
        } catch (Throwable $e) {
            AiRequestLog::create($log + ['status' => 'error', 'error' => mb_substr($e->getMessage(), 0, 300)]);
            throw $e instanceof GeminiException ? $e : new GeminiException('Não foi possível falar com o Gemini agora.', 502, 'gemini_unreachable');
        }
        AiRequestLog::create($log + ['input_tokens' => $out['usage']['prompt'], 'output_tokens' => $out['usage']['output']]);
        $cred->forceFill(['last_used_at' => now()])->save();

        return R::sanitizeAi((array) ($out['json'] ?? []), $safe, $today);
    }

    // ------------------------------------------------------------------ ferramentas (só leitura)

    private function run(WorkshopMember $m, string $tool, string $from, string $to, ?string $label, ?string $search): array
    {
        $ws = $m->workshop_id;
        $per = $label ?? (date('d/m/Y', strtotime($from)).' a '.date('d/m/Y', strtotime($to)));
        $link = fn (string $p) => "/painel/{$ws}/{$p}";

        switch ($tool) {
            case 'revenue':
                $s = app(DashboardService::class)->build($ws, ['from' => $from, 'to' => $to], false, false)['sales'];
                $chg = $s['revenue_change'] !== null ? ' ('.($s['revenue_change'] >= 0 ? '+' : '').number_format((float) $s['revenue_change'], 1, ',', '.').'% sobre o período anterior)' : '';

                return ['answer' => "Faturamento em {$per}: ".R::money($s['revenue_cents'])." em {$s['count']} venda(s){$chg}. Ticket médio ".R::money($s['ticket_cents']).'.',
                    'table' => ['columns' => ['Canal', 'Vendas', 'Valor'], 'rows' => array_map(fn ($c) => [$c['label'] ?? $c['channel'] ?? '—', $c['count'] ?? null, R::money($c['revenue_cents'] ?? $c['cents'] ?? null)], $s['by_channel'] ?? [])],
                    'link' => $link('indicadores')];

            case 'top_profit_projects':
                $orders = collect(app(CostingService::class)->profitability($ws, $from, $to)['orders'])->sortByDesc('profit')->take(5)->values();
                if ($orders->isEmpty()) {
                    return ['answer' => "Nenhum pedido pago com projeto em {$per}.", 'link' => $link('custeio')];
                }
                $top = $orders->first();

                return ['answer' => "Maior lucro em {$per}: {$top['project']} (pedido {$top['order']}), ".R::money($top['profit'])." de lucro, margem ".number_format((float) $top['margin_pct'], 1, ',', '.').'%'
                    .($top['incomplete'] ? '. Atenção: custo incompleto (falta preço ou hora).' : '.'),
                    'table' => ['columns' => ['Projeto', 'Pedido', 'Preço', 'Custo', 'Lucro', 'Margem'], 'rows' => $orders->map(fn ($o) => [$o['project'], $o['order'], R::money($o['price']), R::money($o['cost']), R::money($o['profit']),
                        number_format((float) $o['margin_pct'], 1, ',', '.').'%'.($o['incomplete'] ? ' *' : '')])->all()], 'link' => $link('custeio')];

            case 'sheets_to_buy':
                $mrp = app(MrpService::class)->run($ws);
                $short = array_values(array_filter($mrp['items'], fn ($i) => $i['net'] > 0));
                $sheets = array_filter($short, fn ($i) => $i['item_type'] === 'material');
                if (! $short) {
                    return ['answer' => 'Nada a comprar: o estoque cobre os pedidos em carteira.'.($mrp['warnings'] ? ' Há avisos no MRP (projetos sem plano de corte).' : ''), 'link' => $link('mrp')];
                }

                return ['answer' => count($sheets).' material(is) de chapa e '.(count($short) - count($sheets)).' outro(s) item(ns) em falta. Total de chapas: '
                    .number_format(array_sum(array_column($sheets, 'net')), 0, ',', '.').'.'.($mrp['alerts']['buy_now'] ? " {$mrp['alerts']['buy_now']} precisa(m) ser comprado(s) já." : ''),
                    'table' => ['columns' => ['Item', 'Falta', 'Pedir até', 'Fornecedor'], 'rows' => array_map(fn ($i) => [$i['name'], rtrim(rtrim(number_format((float) $i['net'], 2, ',', '.'), '0'), ',').' '.$i['unit'],
                        $i['order_by'] ? date('d/m/Y', strtotime($i['order_by'])) : '—', $i['vendor'] ?? '—'], array_slice($short, 0, 15))], 'link' => $link('mrp')];

            case 'late_projects':
                $late = ProductionOrder::where('workshop_id', $ws)->whereNotIn('stage', ['ready', 'delivered'])->whereNotNull('due_on')->where('due_on', '<', today())->orderBy('due_on')->limit(20)->get();
                $titles = Project::whereIn('id', $late->pluck('project_id')->filter())->pluck('title', 'id');
                $lateDeliv = Delivery::where('workshop_id', $ws)->whereIn('status', ['scheduled', 'loading'])->where('scheduled_start', '<', now()->subHours(2))->count();

                return ['answer' => $late->isEmpty() ? 'Nenhuma ordem de produção atrasada.' : "{$late->count()} ordem(ns) de produção passou(aram) do prazo.".($lateDeliv ? " E {$lateDeliv} entrega(s) com horário vencido sem saída." : ''),
                    'table' => ['columns' => ['Ordem', 'Projeto', 'Etapa', 'Prazo', 'Dias de atraso'], 'rows' => $late->map(fn ($p) => [$p->code, $titles[$p->project_id] ?? '—', McCatalog::PRODUCTION_STAGES[$p->stage] ?? $p->stage,
                        $p->due_on->format('d/m/Y'), (int) $p->due_on->diffInDays(today())])->all()], 'link' => $link('pcp')];

            case 'overdue_customers':
                $d = app(FinanceService::class)->delinquency($ws);
                $tot = array_sum(array_column($d['customers'], 'open_cents'));

                return ['answer' => $d['customers'] ? count($d['customers']).' cliente(s) com parcela vencida, somando '.R::money($tot).'.' : 'Nenhuma parcela vencida.',
                    'table' => ['columns' => ['Cliente', 'Parcelas', 'Em aberto', 'Vencida desde'], 'rows' => array_map(fn ($c) => [$c['counterparty'], $c['count'], R::money($c['open_cents']), date('d/m/Y', strtotime($c['oldest_due']))], array_slice($d['customers'], 0, 15))],
                    'link' => $link('financeiro')];

            case 'top_sellers':
                $rows = collect(app(FinanceService::class)->commissions($ws, $from, $to))->map(fn ($r) => $r + ['total' => $r['pos_cents'] + $r['orders_cents'], 'n' => $r['pos_count'] + $r['orders_count']])->sortByDesc('total')->values();
                if ($rows->isEmpty()) {
                    return ['answer' => "Nenhuma venda com vendedor informado em {$per}.", 'link' => $link('financeiro')];
                }

                return ['answer' => "Em {$per}, quem mais vendeu foi {$rows[0]['name']}: ".R::money($rows[0]['total'])." em {$rows[0]['n']} venda(s).",
                    'table' => ['columns' => ['Vendedor', 'Vendas', 'Valor'], 'rows' => $rows->map(fn ($r) => [$r['name'], $r['n'], R::money($r['total'])])->all()], 'link' => $link('financeiro')];

            case 'low_stock':
                $low = collect(app(OperationsService::class)->stock($ws))->where('low', true)->values();

                return ['answer' => $low->isEmpty() ? 'Nenhum item abaixo do mínimo.'.(Inventory::where('workshop_id', $ws)->whereNull('min_quantity')->exists() ? ' Itens sem estoque mínimo definido não entram nesta conta.' : '')
                    : "{$low->count()} item(ns) no mínimo ou abaixo.",
                    'table' => ['columns' => ['Item', 'Tipo', 'Saldo', 'Mínimo'], 'rows' => $low->take(20)->map(fn ($i) => [$i['name'], ['hardware' => 'Ferragem', 'material' => 'Material', 'product' => 'Produto'][$i['item_type']] ?? $i['item_type'],
                        $i['quantity'].' '.$i['unit'], $i['min_quantity']])->all()], 'link' => $link('estoque')];

            case 'offcut_savings':
                $s = app(StockService::class)->savings($ws, $from, $to);

                return ['answer' => "Em {$per}: {$s['reused_count']} sobra(s) reaproveitada(s) ({$s['reused_area_m2']} m²), economia líquida de ".R::money($s['net_savings_cents'])
                    .' (chapa nova evitada '.R::money($s['avoided_cents']).' menos o custo das sobras '.R::money($s['offcut_cost_cents']).').'.($s['unpriced'] ? " {$s['unpriced']} sobra(s) sem preço de material ficaram de fora." : '')
                    ." Disponíveis agora: {$s['available_count']} ({$s['available_area_m2']} m²).", 'link' => $link('chapas')];

            case 'project_cost':
                $q = Project::where('workshop_id', $ws);
                foreach (array_slice(explode(' ', (string) $search), 0, 4) as $w) {
                    if (mb_strlen($w) > 1) {
                        $q->where(fn ($x) => $x->whereLikeText('title', "%{$w}%")->orWhereHas('customer', fn ($c) => $c->whereLikeText('name', "%{$w}%")));
                    }
                }
                $found = $search ? $q->orderByDesc('id')->limit(6)->get(['id', 'title']) : collect();
                if ($found->count() !== 1) {
                    return ['answer' => $found->isEmpty() ? 'Não achei o projeto. Diga o nome do projeto ou do cliente (ex.: "custo real do guarda-roupa da Carla").' : 'Achei mais de um projeto. Qual deles?',
                        'choices' => $found->map(fn ($p) => ['label' => $p->title, 'question' => "Qual foi o custo real do projeto {$p->title}?"])->all(), 'link' => $link('custeio')];
                }
                $c = app(CostingService::class)->project($ws, $found[0]->id);

                return ['answer' => "{$c['project']['title']}: custo real ".R::money($c['actual_total']).' (previsto '.R::money($c['planned_total']).')'
                    .($c['price'] !== null ? ', preço '.R::money($c['price']).', lucro '.R::money($c['actual']['profit'] ?? null) : '').'.'
                    .($c['actual_incomplete'] ? ' Incompleto: '.implode(', ', $c['actual_incomplete']).'.' : ''),
                    'table' => ['columns' => ['Item', 'Previsto', 'Real'], 'rows' => array_map(fn ($r) => [$r['label'], R::money($r['planned']), R::money($r['actual'])], $c['rows'])], 'link' => $link('custeio')];

            case 'machine_maintenance':
                $list = collect(app(MachineService::class)->list($m))->where('kind', 'machine');
                $due = $list->filter(fn ($c) => $c['preventive_due'] || $c['status'] === 'maintenance')->values();

                return ['answer' => $due->isEmpty() ? 'Nenhuma máquina com manutenção vencida ou parada.'.($list->whereNull('preventive_every_hours')->count() ? ' Máquinas sem intervalo de preventiva não são avaliadas.' : '')
                    : "{$due->count()} máquina(s) precisa(m) de atenção.",
                    'table' => ['columns' => ['Máquina', 'Situação', 'Horas desde a preventiva', 'Próxima'], 'rows' => $due->map(fn ($c) => [$c['name'], $c['preventive_due'] ? 'Preventiva vencida' : 'Em manutenção',
                        $c['hours_since_preventive'].' h'.($c['preventive_every_hours'] ? " de {$c['preventive_every_hours']} h" : ''), $c['next_maintenance']['due_on'] ?? '—'])->all()], 'link' => $link('maquinas')];

            case 'pending_quotes':
                $qs = Quote::where('workshop_id', $ws)->whereIn('status', ['sent', 'changes_requested'])->with('project:id,title,customer_user_id')->orderBy('sent_at')->limit(20)->get();

                return ['answer' => $qs->isEmpty() ? 'Nenhum orçamento esperando resposta.' : "{$qs->count()} orçamento(s) sem aprovação, somando ".R::money((int) $qs->sum('total_cents')).'.',
                    'table' => ['columns' => ['Orçamento', 'Projeto', 'Valor', 'Enviado', 'Situação'], 'rows' => $qs->map(fn ($q) => [$q->number, $q->project?->title ?? '—', R::money($q->total_cents), $q->sent_at?->format('d/m/Y') ?? '—',
                        $q->status === 'changes_requested' ? 'Pediu alteração' : (($q->valid_until && $q->valid_until->lt(today())) ? 'Vencido' : 'Aguardando')])->all()], 'link' => $link('propostas')];

            case 'open_tickets':
                $t = ServiceTicket::where('workshop_id', $ws)->whereNotIn('status', ['resolved', 'closed', 'rejected'])->orderBy('id')->limit(20)->get();

                return ['answer' => $t->isEmpty() ? 'Nenhum chamado de assistência aberto.' : "{$t->count()} chamado(s) em andamento.",
                    'table' => ['columns' => ['Chamado', 'Problema', 'Situação', 'Aberto em'], 'rows' => $t->map(fn ($x) => [$x->code, McCatalog::SERVICE_CATEGORIES[$x->category] ?? $x->category,
                        McCatalog::TICKET_STATUSES[$x->status] ?? $x->status, $x->created_at?->format('d/m/Y')])->all()], 'link' => $link('assistencia')];

            case 'upcoming_deliveries':
                $list = app(LogisticsService::class)->list($m, ['from' => today()->toDateString(), 'to' => today()->addDays(7)->toDateString(), 'status' => 'scheduled,loading,in_transit,on_site']);
                $list = array_values(array_filter($list, fn ($x) => $x['scheduled_start']));

                return ['answer' => $list ? count($list).' entrega(s)/montagem(ns) nos próximos 7 dias.' : 'Nada agendado para os próximos 7 dias.',
                    'table' => ['columns' => ['Quando', 'Cliente', 'Tipo', 'Equipe'], 'rows' => array_map(fn ($x) => [date('d/m H:i', strtotime($x['scheduled_start'])), $x['order']['customer'] ?? $x['contact_name'] ?? '—', $x['kind_label'], $x['crew'] ?? '—'], $list)],
                    'link' => $link('entregas')];
        }

        throw new TrackingException('unknown_tool', 'Ferramenta desconhecida.', 422);
    }

    public function history(WorkshopMember $m): array
    {
        return AssistantLog::where('workshop_id', $m->workshop_id)->where('user_id', $m->user_id)->orderByDesc('id')->limit(20)->get(['question', 'tool', 'status', 'created_at'])
            ->map(fn ($l) => ['question' => $l->question, 'tool' => $l->tool, 'status' => $l->status, 'at' => $l->created_at?->toIso8601String()])->all();
    }
}
