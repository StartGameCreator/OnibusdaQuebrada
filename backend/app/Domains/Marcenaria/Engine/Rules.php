<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Regras construtivas do motor paramétrico (mm). São padrões de marcenaria configuráveis por marcenaria
 * (tabela mc_parametric_rules) — nunca "verdade universal": cada regra prática vem marcada para conferência
 * com o catálogo do fabricante da chapa/ferragem antes da produção.
 */
final class Rules
{
    public const DEFAULTS = [
        'carcass_t' => 18,          // espessura da caixa (laterais, base, tampo, divisórias, prateleiras)
        'front_t' => 18,            // portas e frentes de gaveta
        'back_t' => 6,              // fundo (HDF)
        'groove_depth' => 8,        // profundidade do canal do fundo
        'back_clearance' => 1,      // folga do fundo dentro do canal, por lado
        'back_setback' => 10,       // distância da borda traseira até o canal
        'back_overlay_inset' => 2,  // recuo do fundo pregado em relação à borda da caixa, por lado
        'door_gap' => 3,            // folga entre portas (metade nas bordas externas)
        'shelf_clearance' => 2,     // folga total da prateleira na largura
        'shelf_front_recess' => 20, // recuo frontal da prateleira
        'rail_width' => 100,        // travessas do balcão
        'slide_side_clearance' => 13, // folga lateral da corrediça telescópica (por lado) — conferir no catálogo
        'drawer_side_t' => 15,
        'drawer_bottom_t' => 6,
        'drawer_box_reduction' => 40, // altura da caixa da gaveta = frente − este valor
        'drawer_rear_clearance' => 10,
        'drawer_front_height' => 150, // frente da gaveta quando há gaveta sobre portas
        'door_max_width' => 600,
        'door_min_width' => 120,
        'grain' => 0,               // 1 = padrão com veio (peças orientadas pelo veio)
        'band_carcass' => 0.45,     // fita de borda da caixa (mm)
        'band_front' => 1.0,        // fita de portas e frentes (mm)
        'sheet_length' => 2750,     // chapa padrão para aviso de peça grande (o plano de corte usa a chapa real)
        'sheet_width' => 1850,
    ];

    /** Limites aceitos para personalização (mín, máx). */
    private const LIMITS = [
        'carcass_t' => [12, 25], 'front_t' => [12, 25], 'back_t' => [3, 18], 'groove_depth' => [5, 12], 'back_clearance' => [0, 3], 'back_setback' => [0, 30],
        'back_overlay_inset' => [0, 5], 'door_gap' => [1, 6], 'shelf_clearance' => [0, 6], 'shelf_front_recess' => [0, 60], 'rail_width' => [60, 150],
        'slide_side_clearance' => [10, 20], 'drawer_side_t' => [12, 18], 'drawer_bottom_t' => [3, 15], 'drawer_box_reduction' => [20, 80],
        'drawer_rear_clearance' => [5, 40], 'drawer_front_height' => [100, 400], 'door_max_width' => [300, 900], 'door_min_width' => [80, 300], 'grain' => [0, 1],
        'band_carcass' => [0, 3], 'band_front' => [0, 3], 'sheet_length' => [1800, 3700], 'sheet_width' => [900, 2200],
    ];

    /** Quantidade de dobradiças pela altura da porta: [altura máx (mm), quantidade]. Regra prática — confira o fabricante (peso e largura da porta mudam). */
    public const HINGES_BY_HEIGHT = [[900, 2], [1500, 3], [2000, 4], [2400, 5]];

    /** Minifix/cavilhas por ligação, pela profundidade da peça: [profundidade máx, quantidade]. */
    public const FIXINGS_BY_DEPTH = [[400, 2], [600, 3], [PHP_INT_MAX, 4]];

    /** Vão livre máximo de prateleira sem apoio, por espessura (regra prática contra envergamento). */
    public const SHELF_SPAN_MAX = [15 => 700, 18 => 900, 25 => 1200];

    /** Comprimentos comerciais de corrediça telescópica (mm). */
    public const SLIDE_LENGTHS = [250, 300, 350, 400, 450, 500, 550];

    /** Pés niveladores por largura do módulo: [largura máx, quantidade]. */
    public const FEET_BY_WIDTH = [[1000, 4], [PHP_INT_MAX, 6]];

    public const BACK_NAIL_SPACING = 150;

    /** @var array<string, int|float> */
    public readonly array $v;

    /** @param array<string, mixed> $overrides */
    public function __construct(array $overrides = [])
    {
        $v = self::DEFAULTS;
        foreach ($overrides as $k => $x) {
            if (! array_key_exists($k, self::DEFAULTS)) {
                throw new EngineError('rule_unknown', "Regra desconhecida: {$k}.");
            }
            if (! is_numeric($x)) {
                throw new EngineError('rule_invalid', "Regra {$k} precisa ser número.");
            }
            $x = is_float(self::DEFAULTS[$k]) ? round((float) $x, 2) : (int) $x;
            [$min, $max] = self::LIMITS[$k];
            if ($x < $min || $x > $max) {
                throw new EngineError('rule_out_of_range', "Regra {$k} fora do intervalo ({$min} a {$max}).");
            }
            $v[$k] = $x;
        }
        $this->v = $v;
    }

    public function i(string $k): int
    {
        return (int) $this->v[$k];
    }

    public function f(string $k): float
    {
        return (float) $this->v[$k];
    }

    public static function pick(array $table, int $value): ?int
    {
        foreach ($table as [$max, $n]) {
            if ($value <= $max) {
                return $n;
            }
        }

        return null;
    }

    public function shelfSpanMax(int $t): int
    {
        $best = self::SHELF_SPAN_MAX[18];
        foreach (self::SHELF_SPAN_MAX as $th => $span) {
            if ($t >= $th) {
                $best = $span;
            }
        }

        return $best;
    }
}
