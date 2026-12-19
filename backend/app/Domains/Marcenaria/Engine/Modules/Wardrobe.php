<?php

namespace App\Domains\Marcenaria\Engine\Modules;

use App\Domains\Marcenaria\Engine\Builder;

/** Guarda-roupa: laterais passantes, base sobre rodapé, divisórias entre base e tampo, maleiro + cabideiro e prateleiras por vão, portas de abrir. */
final class Wardrobe extends Module
{
    public static function name(): string
    {
        return 'Guarda-roupa';
    }

    public static function category(): string
    {
        return 'guarda_roupa';
    }

    public static function schema(): array
    {
        return [
            'width' => ['type' => 'int', 'label' => 'Largura', 'unit' => 'mm', 'min' => 500, 'max' => 3000, 'default' => null, 'dimension' => true],
            'height' => ['type' => 'int', 'label' => 'Altura', 'unit' => 'mm', 'min' => 1200, 'max' => 2750, 'default' => null, 'dimension' => true],
            'depth' => ['type' => 'int', 'label' => 'Profundidade da caixa (sem portas)', 'unit' => 'mm', 'min' => 400, 'max' => 700, 'default' => null, 'dimension' => true],
            'bays' => ['type' => 'int', 'label' => 'Vãos', 'min' => 1, 'max' => 6, 'default' => 2],
            'doors_per_bay' => ['type' => 'int', 'label' => 'Portas por vão', 'min' => 0, 'max' => 2, 'default' => 1],
            'shelves_per_bay' => ['type' => 'int', 'label' => 'Prateleiras nos vãos sem cabideiro', 'min' => 0, 'max' => 8, 'default' => 4],
            'rail_bays' => ['type' => 'int', 'label' => 'Vãos com cabideiro (da esquerda)', 'min' => 0, 'max' => 6, 'default' => 1],
            'plinth_height' => ['type' => 'int', 'label' => 'Altura do rodapé', 'unit' => 'mm', 'min' => 0, 'max' => 150, 'default' => 70],
            'back_mode' => ['type' => 'enum', 'label' => 'Fundo', 'options' => ['groove', 'overlay'], 'default' => 'groove'],
        ];
    }

    public function build(Builder $b, array $p, int $ox): void
    {
        $this->r = $b->rules;
        [$W, $H, $D, $n, $ph] = [$p['width'], $p['height'], $p['depth'], $p['bays'], $p['plinth_height']];
        $t = $this->r->i('carcass_t');
        $iw = $W - 2 * $t;
        $g = $this->depthGeometry($p['back_mode'], $D);
        if ($p['rail_bays'] > $n) {
            $b->error('rail_bays', "Há {$p['rail_bays']} vãos com cabideiro, mas só {$n} vãos.");

            return;
        }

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

        // Vãos e divisórias (a divisória para na frente do fundo em canal)
        $dh = $H - $ph - 2 * $t;
        $divDepth = $p['back_mode'] === 'groove' ? $g['innerDepth'] : $g['dp'];
        $bays = self::split($iw - ($n - 1) * $t, $n);
        $x = $ox + $t;
        for ($i = 0; $i < $n; $i++) {
            $bw = $bays[$i];
            $attach = $side;
            if ($i > 0) {
                $div = $b->part('Divisória', 'divider', 'carcass', $dh, $divDepth, $t, ['A1'], [$x - $t, $ph + $t, $g['innerZ'], $t, $dh, $divDepth]);
                $b->fixed($div, $base, $divDepth);
                $b->fixed($div, $top, $divDepth);
                $attach = $div;
            }
            if ($i < $p['rail_bays']) {
                // Maleiro a 400 mm do tampo e cabideiro 60 mm abaixo dele
                $ys = $H - $t - 400 - $t;
                $sw = $bw - $this->r->i('shelf_clearance');
                $m = $b->part('Prateleira (maleiro)', 'shelf', 'carcass', $sw, $g['shelfDepth'], $t, ['A1'], [$x + 1, $ys, $g['innerZ'], $sw, $t, $g['shelfDepth']]);
                $b->joint($m, $attach, 'suporte', 'suporte_prateleira', 4);
                $b->hw('suporte_prateleira', 4, 'quatro suportes por prateleira regulável');
                $b->hw('tubo_cabideiro', 1, 'um tubo por vão com cabideiro, cortado na largura do vão menos 2 mm', ($bw - 2).' mm');
                $b->hw('suporte_cabideiro', 2, 'dois suportes por tubo');
                if ($ys - 60 - ($ph + $t) < 1000) {
                    $b->warn('rail_low', 'Altura livre sob o cabideiro menor que 1000 mm: roupas compridas não cabem.');
                }
            } else {
                $this->shelves($b, $p['shelves_per_bay'], $x, $bw, $ph + $t, $H - $t, $g['innerZ'], $g['shelfDepth'], $attach);
            }
            $x += $bw + $t;
        }

        $gap = $this->r->i('door_gap');
        $nd = $n * $p['doors_per_bay'];
        $this->doors($b, $nd, $ox, $W, $ph + intdiv($gap, 2), $H - $ph - $gap, $g['z0'] + $g['dp'], [$side]);
        $b->warn('anti_tip', 'Guarda-roupa alto: fixar na parede contra tombamento.');
    }
}
