<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Custeio por projeto (ADR-078, seção 26): previsto × realizado por categoria, lucro bruto, margem e markup.
 * Margem = lucro ÷ preço; markup = lucro ÷ custo — nunca confundidos. Categoria sem valor (null) não vira zero:
 * marca o resultado como incompleto e é listada. PHP puro, centavos.
 */
final class ProjectCost
{
    public const CATEGORIES = ['sheets' => 'Chapas', 'offcuts' => 'Sobras usadas', 'hardware' => 'Ferragens', 'edge' => 'Fita de borda', 'consumables' => 'Colas e consumíveis',
        'labor' => 'Horas de trabalho', 'machine' => 'Horas de máquina', 'energy' => 'Energia elétrica', 'outsourced' => 'Serviços terceirizados', 'travel' => 'Deslocamento',
        'packing' => 'Embalagem', 'transport' => 'Transporte', 'assembly' => 'Montagem', 'rework' => 'Retrabalho', 'overhead' => 'Despesas indiretas', 'taxes' => 'Impostos',
        'fees' => 'Taxas de pagamento', 'commissions' => 'Comissões'];

    /**
     * @param  array<string, ?int>  $planned
     * @param  array<string, ?int>  $actual
     */
    public static function compare(?int $price, array $planned, array $actual): array
    {
        $rows = [];
        $pt = $at = 0;
        $missingP = $missingA = [];
        foreach (self::CATEGORIES as $k => $label) {
            $p = $planned[$k] ?? null;
            $a = $actual[$k] ?? null;
            if (! array_key_exists($k, $planned) && ! array_key_exists($k, $actual)) {
                continue;
            }
            if ($p === null && array_key_exists($k, $planned)) {
                $missingP[] = $label;
            }
            if ($a === null && array_key_exists($k, $actual)) {
                $missingA[] = $label;
            }
            $pt += $p ?? 0;
            $at += $a ?? 0;
            $rows[] = ['key' => $k, 'label' => $label, 'planned' => $p, 'actual' => $a, 'deviation' => $p !== null && $a !== null ? $a - $p : null,
                'deviation_pct' => $p ? ($a !== null ? round(($a - $p) * 100 / $p, 1) : null) : null];
        }
        $calc = fn (int $cost) => $price === null ? ['profit' => null, 'margin_pct' => null, 'markup_pct' => null]
            : ['profit' => $price - $cost, 'margin_pct' => $price > 0 ? round(($price - $cost) * 100 / $price, 1) : null, 'markup_pct' => $cost > 0 ? round(($price - $cost) * 100 / $cost, 1) : null];

        return ['price' => $price, 'rows' => $rows, 'planned_total' => $pt, 'actual_total' => $at, 'deviation' => $at - $pt,
            'planned' => $calc($pt), 'actual' => $calc($at), 'planned_incomplete' => $missingP, 'actual_incomplete' => $missingA];
    }

    /** Custo de máquina e energia de uma etapa: minutos × custo/hora; kW × horas × preço do kWh. Null quando falta o dado. */
    public static function machine(int $minutes, ?int $hourlyCents, ?float $kw, ?int $kwhCents): array
    {
        return ['machine' => $hourlyCents === null ? null : intdiv($minutes * $hourlyCents + 59, 60),
            'energy' => $kw === null || $kwhCents === null ? null : (int) ceil(round($kw * $minutes / 60 * $kwhCents, 6))];
    }
}
