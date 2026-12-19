<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Indicadores do painel executivo do ERP (ADR-073). PHP puro, centavos inteiros.
 * Margem = lucro ÷ preço de venda; markup = lucro ÷ custo — nunca confundir (seção 26 do prompt do ERP).
 */
final class Kpi
{
    /** Período anterior de mesmo tamanho, imediatamente antes. Datas AAAA-MM-DD, inclusivas. */
    public static function previousPeriod(string $from, string $to): array
    {
        $f = new \DateTimeImmutable($from);
        $t = new \DateTimeImmutable($to);
        $days = (int) $f->diff($t)->days + 1;

        return [$f->modify("-{$days} days")->format('Y-m-d'), $f->modify('-1 day')->format('Y-m-d')];
    }

    /** Variação percentual com 1 casa; nula quando não há base de comparação. */
    public static function change(int|float $current, int|float $previous): ?float
    {
        return $previous == 0 ? null : round(($current - $previous) / abs($previous) * 100, 1);
    }

    /** Orçamentos aprovados ÷ orçamentos decididos ou enviados no período, em %. */
    public static function conversion(int $approved, int $sent): ?float
    {
        return $sent <= 0 ? null : round($approved / $sent * 100, 1);
    }

    /** Ticket médio em centavos (arredonda meio para cima). */
    public static function ticket(int $revenueCents, int $count): ?int
    {
        return $count <= 0 ? null : intdiv($revenueCents * 2 + $count, 2 * $count);
    }

    /** Margem sobre o preço (%). */
    public static function margin(int $revenueCents, int $costCents): ?float
    {
        return $revenueCents <= 0 ? null : round(($revenueCents - $costCents) / $revenueCents * 100, 1);
    }

    /** Markup sobre o custo (%). */
    public static function markup(int $revenueCents, int $costCents): ?float
    {
        return $costCents <= 0 ? null : round(($revenueCents - $costCents) / $costCents * 100, 1);
    }

    /** Margem de contribuição = receita − custos variáveis (material, comissão, tarifa, imposto). */
    public static function contribution(int $revenueCents, int $variableCents): array
    {
        $c = $revenueCents - $variableCents;

        return ['cents' => $c, 'pct' => $revenueCents > 0 ? round($c / $revenueCents * 100, 1) : null];
    }

    /**
     * Série diária completa (dias sem venda = 0).
     *
     * @param  array<string,int>  $byDay  'AAAA-MM-DD' => centavos
     * @return list<array{day:string, cents:int}>
     */
    public static function dailySeries(array $byDay, string $from, string $to): array
    {
        $out = [];
        $d = new \DateTimeImmutable($from);
        $end = new \DateTimeImmutable($to);
        $guard = 0;
        while ($d <= $end && $guard++ < 1000) {
            $k = $d->format('Y-m-d');
            $out[] = ['day' => $k, 'cents' => (int) ($byDay[$k] ?? 0)];
            $d = $d->modify('+1 day');
        }

        return $out;
    }
}
