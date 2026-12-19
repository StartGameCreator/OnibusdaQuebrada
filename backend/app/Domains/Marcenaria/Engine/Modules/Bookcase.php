<?php

namespace App\Domains\Marcenaria\Engine\Modules;

use App\Domains\Marcenaria\Engine\Builder;

/** Estante / nicho aberto: laterais passantes, base e tampo, colunas com divisórias e prateleiras reguláveis. */
final class Bookcase extends Module
{
    public static function name(): string
    {
        return 'Estante';
    }

    public static function category(): string
    {
        return 'estante';
    }

    public static function schema(): array
    {
        return [
            'width' => ['type' => 'int', 'label' => 'Largura', 'unit' => 'mm', 'min' => 200, 'max' => 2400, 'default' => null, 'dimension' => true],
            'height' => ['type' => 'int', 'label' => 'Altura', 'unit' => 'mm', 'min' => 200, 'max' => 2750, 'default' => null, 'dimension' => true],
            'depth' => ['type' => 'int', 'label' => 'Profundidade', 'unit' => 'mm', 'min' => 150, 'max' => 600, 'default' => null, 'dimension' => true],
            'columns' => ['type' => 'int', 'label' => 'Colunas', 'min' => 1, 'max' => 8, 'default' => 1],
            'shelves_per_column' => ['type' => 'int', 'label' => 'Prateleiras por coluna', 'min' => 0, 'max' => 10, 'default' => 3],
            'plinth_height' => ['type' => 'int', 'label' => 'Altura do rodapé', 'unit' => 'mm', 'min' => 0, 'max' => 150, 'default' => 0],
            'back_mode' => ['type' => 'enum', 'label' => 'Fundo', 'options' => ['overlay', 'groove', 'none'], 'default' => 'overlay'],
        ];
    }

    public function build(Builder $b, array $p, int $ox): void
    {
        $this->r = $b->rules;
        [$W, $H, $D, $n, $ph] = [$p['width'], $p['height'], $p['depth'], $p['columns'], $p['plinth_height']];
        $t = $this->r->i('carcass_t');
        $iw = $W - 2 * $t;
        $g = $this->depthGeometry($p['back_mode'], $D);

        $side = $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox, 0, $g['z0'], $t, $H, $g['dp']]);
        $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox + $W - $t, 0, $g['z0'], $t, $H, $g['dp']]);
        $base = $b->part('Base', 'base', 'carcass', $iw, $g['dp'], $t, ['A1'], [$ox + $t, $ph, $g['z0'], $iw, $t, $g['dp']]);
        $top = $b->part('Tampo', 'top', 'carcass', $iw, $g['dp'], $t, ['A1'], [$ox + $t, $H - $t, $g['z0'], $iw, $t, $g['dp']]);
        $b->fixed($base, $side, $g['dp'], 2);
        $b->fixed($top, $side, $g['dp'], 2);
        if ($ph > 0) {
            $plinth = $b->part('Rodapé', 'kick', 'carcass', $iw, $ph, $t, ['A1'], [$ox + $t, 0, $g['z0'] + $g['dp'] - 30 - $t, $iw, $ph, $t]);
            $b->fixed($plinth, $side, $ph, 2);
        }
        $this->back($b, $p['back_mode'], $ox, $W, $ph + $t, $H - $t, $ph, $H, [$side, $base, $top]);
        if ($p['back_mode'] === 'none' && $H > 1200) {
            $b->warn('no_back_racking', 'Estante alta sem fundo fica sem travamento: prever fundo, travessa traseira ou fixação na parede.');
        }

        $dh = $H - $ph - 2 * $t;
        $divDepth = $p['back_mode'] === 'groove' ? $g['innerDepth'] : $g['dp'];
        $cols = self::split($iw - ($n - 1) * $t, $n);
        $x = $ox + $t;
        for ($i = 0; $i < $n; $i++) {
            $attach = $side;
            if ($i > 0) {
                $div = $b->part('Divisória', 'divider', 'carcass', $dh, $divDepth, $t, ['A1'], [$x - $t, $ph + $t, $g['innerZ'], $t, $dh, $divDepth]);
                $b->fixed($div, $base, $divDepth);
                $b->fixed($div, $top, $divDepth);
                $attach = $div;
            }
            $this->shelves($b, $p['shelves_per_column'], $x, $cols[$i], $ph + $t, $H - $t, $g['innerZ'], $g['shelfDepth'], $attach);
            $x += $cols[$i] + $t;
        }
        if ($H > 1500) {
            $b->warn('anti_tip', 'Estante alta: fixar na parede contra tombamento.');
        }
    }
}
