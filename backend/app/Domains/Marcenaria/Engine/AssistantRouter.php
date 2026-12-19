<?php

namespace App\Domains\Marcenaria\Engine;

use DateTimeImmutable;

/**
 * Assistente do ERP (ADR-082), PHP puro: entende a pergunta por regras (sem IA) e escolhe UMA ferramenta da lista
 * fechada, com o período e o termo de busca. Não gera consulta nem número: só a ferramenta, que lê os dados por
 * serviços do sistema com a permissão da pessoa. A IA (quando ligada) só pode devolver uma destas ferramentas.
 */
final class AssistantRouter
{
    /** ferramenta => [rótulo, usa período?, usa busca?] */
    public const TOOLS = [
        'revenue' => ['Faturamento do período', true, false],
        'top_profit_projects' => ['Projetos mais lucrativos', true, false],
        'sheets_to_buy' => ['Chapas e materiais a comprar', false, false],
        'late_projects' => ['Projetos atrasados', false, false],
        'overdue_customers' => ['Clientes com parcelas vencidas', false, false],
        'top_sellers' => ['Desempenho dos vendedores', true, false],
        'low_stock' => ['Itens acabando no estoque', false, false],
        'offcut_savings' => ['Economia com sobras', true, false],
        'project_cost' => ['Custo real de um projeto', false, true],
        'machine_maintenance' => ['Máquinas e manutenção', false, false],
        'pending_quotes' => ['Orçamentos sem resposta', false, false],
        'open_tickets' => ['Chamados de assistência abertos', false, false],
        'upcoming_deliveries' => ['Entregas e montagens agendadas', false, false],
    ];

    private const MONTHS = ['janeiro' => 1, 'fevereiro' => 2, 'marco' => 3, 'abril' => 4, 'maio' => 5, 'junho' => 6, 'julho' => 7, 'agosto' => 8, 'setembro' => 9, 'outubro' => 10, 'novembro' => 11, 'dezembro' => 12];

    public static function normalize(string $s): string
    {
        $s = mb_strtolower(trim($s));
        $s = strtr($s, ['á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ü' => 'u', 'ç' => 'c']);

        return (string) preg_replace('/\s+/', ' ', preg_replace('/[^a-z0-9\- ]/', ' ', $s));
    }

    /** @return array{from:string, to:string, label:string} período citado na pergunta (padrão: este mês até hoje). */
    public static function period(string $text, string $today): array
    {
        $t = self::normalize($text);
        $d = new DateTimeImmutable($today);
        $f = fn (DateTimeImmutable $a, DateTimeImmutable $b, string $l) => ['from' => $a->format('Y-m-d'), 'to' => $b->format('Y-m-d'), 'label' => $l];
        if (preg_match('/ultimos? (\d{1,3}) dias/', $t, $m)) {
            $n = max(1, min(366, (int) $m[1]));

            return $f($d->modify('-'.($n - 1).' days'), $d, "últimos {$n} dias");
        }
        if (preg_match('/\bontem\b/', $t)) {
            return $f($d->modify('-1 day'), $d->modify('-1 day'), 'ontem');
        }
        if (preg_match('/\bhoje\b/', $t)) {
            return $f($d, $d, 'hoje');
        }
        if (preg_match('/semana passada/', $t)) {
            $mon = $d->modify('monday this week')->modify('-7 days');

            return $f($mon, $mon->modify('+6 days'), 'semana passada');
        }
        if (preg_match('/(esta|nesta|essa|nessa) semana/', $t)) {
            return $f($d->modify('monday this week'), $d, 'esta semana');
        }
        if (preg_match('/mes passado|ultimo mes/', $t)) {
            $a = $d->modify('first day of last month');

            return $f($a, $a->modify('last day of this month'), 'mês passado');
        }
        if (preg_match('/ano passado/', $t)) {
            $y = (int) $d->format('Y') - 1;

            return $f(new DateTimeImmutable("{$y}-01-01"), new DateTimeImmutable("{$y}-12-31"), "{$y}");
        }
        if (preg_match('/(este|neste|esse|nesse) ano|no ano/', $t)) {
            return $f(new DateTimeImmutable($d->format('Y').'-01-01'), $d, 'este ano');
        }
        if (preg_match('/\b(janeiro|fevereiro|marco|abril|maio|junho|julho|agosto|setembro|outubro|novembro|dezembro)\b(?: de (\d{4}))?/', $t, $m)) {
            $mo = self::MONTHS[$m[1]];
            $y = isset($m[2]) ? (int) $m[2] : ((int) $d->format('n') >= $mo ? (int) $d->format('Y') : (int) $d->format('Y') - 1); // mês ainda não chegou = do ano passado
            $a = new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $mo));
            $b = $a->modify('last day of this month');

            return $f($a, $b > $d ? $d : $b, $m[1] === 'marco' ? "março de {$y}" : "{$m[1]} de {$y}");
        }

        return $f($d->modify('first day of this month'), $d, 'este mês');
    }

    /** @return array{tool:?string, search:?string, scores:array<string,int>} */
    public static function route(string $text): array
    {
        $t = ' '.self::normalize($text).' ';
        $has = fn (string $re) => (bool) preg_match('/'.$re.'/', $t);
        $s = array_fill_keys(array_keys(self::TOOLS), 0);
        $parcela = $has('parcela|inadimpl|devendo|em aberto|vencid|nao pag|boleto');
        if ($has('fatur|receita|quanto (eu )?vendi|quanto entrou|total (de )?vendas|vendas d[oa]')) {
            $s['revenue'] += 3;
        }
        if ($has('lucr|rentab|margem')) {
            $s['top_profit_projects'] += 3;
        }
        if ($has('chapa|material|materiais|mdf') && $has('compr|precis|falt|necessi')) {
            $s['sheets_to_buy'] += 4;
        }
        if ($has('atras') && ! $parcela) {
            $s['late_projects'] += 3;
        }
        if ($has('projet|pedido|producao|ordem|entrega') && $has('atras|prazo venc|fora do prazo')) {
            $s['late_projects'] += 2;
        }
        if ($parcela && $has('client|parcela|receb|inadimpl|devendo')) {
            $s['overdue_customers'] += 4;
        }
        if ($has('vendedor|vendedores|quem (mais )?vend|desempenho|comiss')) {
            $s['top_sellers'] += 4;
        }
        if ($has('acaband|acabou|estoque baixo|abaixo do minimo|em falta|repor')) {
            $s['low_stock'] += 3;
        }
        if ($has('ferrag|dobradic|corredic|puxador|parafus') && $has('acab|falt|estoque|repor')) {
            $s['low_stock'] += 2;
        }
        if ($has('sobra|retalho|reaproveit|economi')) {
            $s['offcut_savings'] += 4;
        }
        if ($has('custo real|quanto custou|custo d[oaeis]|custou')) {
            $s['project_cost'] += 4;
        }
        if ($has('maquina|seccionadora|coladeira|cnc|serra') || $has('manutenc')) {
            $s['machine_maintenance'] += $has('manutenc|revis|preventiv|quebrad|parad') ? 4 : 2;
        }
        if ($has('orcament|proposta') && $has('nao (foram |foi )?aprov|aguard|pendent|sem resposta|em aberto|abert|esperando')) {
            $s['pending_quotes'] += 4;
        }
        if ($has('chamado|assistencia|reclama|garantia')) {
            $s['open_tickets'] += 3;
        }
        if ($has('entrega|montage|instala') && $has('agend|marcad|proxim|amanha|hoje|semana')) {
            $s['upcoming_deliveries'] += 3;
        }
        arsort($s);
        $tool = (int) reset($s) > 0 ? (string) key($s) : null;

        return ['tool' => $tool, 'search' => $tool === 'project_cost' ? self::searchTerm($text) : null, 'scores' => array_filter($s)];
    }

    /** Termo para achar o projeto ("custo real deste guarda-roupa da Carla" → "guarda-roupa carla"). */
    public static function searchTerm(string $text): ?string
    {
        $stop = ['qual', 'quais', 'foi', 'e', 'o', 'a', 'os', 'as', 'do', 'da', 'dos', 'das', 'de', 'deste', 'desta', 'desse', 'dessa', 'este', 'esta', 'esse', 'essa', 'meu', 'minha', 'custo', 'real',
            'quanto', 'custou', 'projeto', 'pedido', 'no', 'na', 'um', 'uma', 'pra', 'para', 'que', 'me', 'diga', 'mostre', 'final'];
        $words = array_filter(explode(' ', self::normalize($text)), fn ($w) => $w !== '' && ! in_array($w, $stop, true) && mb_strlen($w) > 1);

        return $words ? mb_substr(implode(' ', $words), 0, 60) : null;
    }

    /** Travas da resposta da IA (pública e pura para teste): ferramenta da lista, datas válidas e até 5 anos, busca curta. */
    public static function sanitizeAi(array $j, string $question, string $today): array
    {
        $tool = in_array($j['tool'] ?? null, array_keys(self::TOOLS), true) ? $j['tool'] : null;
        $fallback = self::period($question, $today);
        $ok = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false && $d >= date('Y-m-d', strtotime($today.' -5 years')) && $d <= $today;
        [$from, $to] = $ok($j['from'] ?? null) && $ok($j['to'] ?? null) && $j['from'] <= $j['to'] ? [$j['from'], $j['to']] : [$fallback['from'], $fallback['to']];
        $search = isset($j['search']) && is_string($j['search']) ? mb_substr(trim(preg_replace('/[^\pL\pN \-]/u', '', $j['search'])), 0, 60) : null;

        return ['tool' => $tool, 'from' => $from, 'to' => $to, 'label' => null, 'search' => $tool === 'project_cost' ? ($search ?: self::searchTerm($question)) : null];
    }

    /** Dinheiro em reais para o texto da resposta. */
    public static function money(?int $cents): string
    {
        return $cents === null ? 'não calculado' : 'R$ '.number_format($cents / 100, 2, ',', '.');
    }
}
