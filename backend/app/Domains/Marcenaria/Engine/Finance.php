<?php

namespace App\Domains\Marcenaria\Engine;

use DateTimeImmutable;

/**
 * Regras do financeiro (ADR-078, seção 25). PHP puro, centavos, datas AAAA-MM-DD.
 * Situação separa previsto, vencido, parcial, liquidado, cancelado, estornado e renegociado; DRE por competência ou caixa;
 * projeção diária de saldo; idade da inadimplência; sugestão de conciliação.
 */
final class Finance
{
    public const STATES = ['forecast' => 'Previsto', 'overdue' => 'Vencido', 'partial' => 'Parcial', 'settled' => 'Liquidado', 'cancelled' => 'Cancelado',
        'reversed' => 'Estornado', 'renegotiated' => 'Renegociado'];

    public static function state(string $status, int $amount, int $paidPrincipal, string $due, string $today): string
    {
        return match (true) {
            in_array($status, ['cancelled', 'reversed', 'renegotiated'], true) => $status,
            $status === 'paid' || ($amount > 0 && $paidPrincipal >= $amount) => 'settled',
            $paidPrincipal > 0 => $due < $today ? 'overdue' : 'partial',
            $due < $today => 'overdue',
            default => 'forecast',
        };
    }

    /**
     * Baixa: quanto do título a quantia recebida/paga abate. Juros não abatem principal; desconto abate sem entrar dinheiro.
     * Não deixa abater mais que o saldo.
     */
    public static function settle(int $open, int $cash, int $interest, int $discount): array
    {
        if ($cash < 0 || $interest < 0 || $discount < 0) {
            throw new EngineError('bad_settlement', 'Valores da baixa não podem ser negativos.');
        }
        if ($interest > $cash) {
            throw new EngineError('bad_settlement', 'Juros maiores que o valor recebido.');
        }
        $principal = $cash - $interest + $discount;
        if ($principal <= 0) {
            throw new EngineError('bad_settlement', 'Informe um valor para a baixa.');
        }
        if ($principal > $open) {
            throw new EngineError('over_settlement', 'A baixa passa do saldo em aberto ('.number_format($open / 100, 2, ',', '.').').');
        }

        return ['principal' => $principal, 'remaining' => $open - $principal];
    }

    /** Inadimplência por idade: 1–30, 31–60, 61–90, mais de 90 dias. @param list<array{due: string, open: int}> $rows */
    public static function aging(array $rows, string $today): array
    {
        $b = ['1_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0];
        $n = $b;
        $t = new DateTimeImmutable($today);
        foreach ($rows as $r) {
            $days = (int) (new DateTimeImmutable($r['due']))->diff($t)->format('%r%a');
            if ($days < 1 || $r['open'] <= 0) {
                continue;
            }
            $k = $days <= 30 ? '1_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus'));
            $b[$k] += $r['open'];
            $n[$k]++;
        }

        return ['cents' => $b, 'count' => $n, 'total_cents' => array_sum($b)];
    }

    /**
     * DRE gerencial. Cada linha: grupo da conta, natureza (receivable|payable) e valor. Receita soma recebíveis e desconta
     * pagáveis; deduções, custos e despesas somam pagáveis e descontam recebíveis (ex.: devolução de fornecedor reduz custo);
     * financeiro é líquido (recebido − pago). Grupo "off" (adiantamentos, transferências) fica fora.
     *
     * @param  list<array{group: string, kind: string, cents: int}>  $rows
     */
    public static function dre(array $rows): array
    {
        $g = ['revenue' => 0, 'deductions' => 0, 'cost' => 0, 'expense' => 0, 'financial' => 0, 'unclassified' => 0];
        foreach ($rows as $r) {
            $grp = $r['group'];
            if ($grp === 'off') {
                continue;
            }
            $sign = in_array($grp, ['revenue', 'financial'], true) ? ($r['kind'] === 'receivable' ? 1 : -1) : ($r['kind'] === 'payable' ? 1 : -1);
            if (! array_key_exists($grp, $g)) {
                $grp = 'unclassified';
                $sign = $r['kind'] === 'receivable' ? 1 : -1;
            }
            $g[$grp] += $sign * $r['cents'];
        }
        $net = $g['revenue'] - $g['deductions'];
        $gross = $net - $g['cost'];
        $op = $gross - $g['expense'];
        $result = $op + $g['financial'] + $g['unclassified'];
        $pct = fn (int $v) => $net > 0 ? round($v * 100 / $net, 1) : null;

        return $g + ['net_revenue' => $net, 'gross_profit' => $gross, 'operating_result' => $op, 'result' => $result,
            'gross_margin_pct' => $pct($gross), 'operating_margin_pct' => $pct($op), 'net_margin_pct' => $pct($result)];
    }

    /**
     * Projeção diária de saldo a partir do saldo de hoje com os títulos em aberto (vencidos entram hoje).
     *
     * @param  list<array{date: string, cents: int}>  $flows  + entrada, − saída
     */
    public static function projection(int $balance, array $flows, string $today, int $days): array
    {
        $by = [];
        foreach ($flows as $f) {
            $d = max($f['date'], $today);
            $by[$d] = ($by[$d] ?? 0) + $f['cents'];
        }
        $out = [];
        $min = ['date' => $today, 'balance' => $balance];
        $t = new DateTimeImmutable($today);
        for ($i = 0; $i <= $days; $i++) {
            $d = $t->modify("+{$i} days")->format('Y-m-d');
            $balance += $by[$d] ?? 0;
            $out[] = ['date' => $d, 'in_out' => $by[$d] ?? 0, 'balance' => $balance];
            if ($balance < $min['balance']) {
                $min = ['date' => $d, 'balance' => $balance];
            }
        }

        $neg = null;
        foreach ($out as $x) {
            if ($x['balance'] < 0) {
                $neg = $x['date'];
                break;
            }
        }

        return ['days' => $out, 'min' => $min, 'first_negative' => $neg];
    }

    /**
     * Sugestões de conciliação para uma linha do extrato: valor igual (obrigatório), data próxima, texto parecido.
     *
     * @param  list<array{id: int, cents: int, date: string, text: string}>  $candidates  valores com sinal (+ receber, − pagar)
     */
    public static function match(int $cents, string $date, string $text, array $candidates, int $toleranceDays = 7): array
    {
        $words = fn (string $s) => array_filter(preg_split('/[^a-z0-9]+/', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s)), fn ($w) => strlen($w) >= 3);
        $mine = $words($text);
        $out = [];
        foreach ($candidates as $c) {
            if ($c['cents'] !== $cents) {
                continue;
            }
            $gap = abs((int) (new DateTimeImmutable($c['date']))->diff(new DateTimeImmutable($date))->format('%r%a'));
            if ($gap > $toleranceDays) {
                continue;
            }
            $common = count(array_intersect($mine, $words($c['text'])));
            $out[] = ['id' => $c['id'], 'score' => 100 - $gap * 8 + min(3, $common) * 10, 'days' => $gap];
        }
        usort($out, fn ($a, $b) => [$b['score'], $a['id']] <=> [$a['score'], $b['id']]);

        return $out;
    }
}
