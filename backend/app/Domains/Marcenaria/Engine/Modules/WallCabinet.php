<?php

namespace App\Domains\Marcenaria\Engine\Modules;

use App\Domains\Marcenaria\Engine\Builder;

/** Armário aéreo: caixa fechada (base e tampo entre as laterais), fundo em canal, portas de abrir, suporte de parede. */
final class WallCabinet extends Module
{
    public static function name(): string
    {
        return 'Armário aéreo';
    }

    public static function category(): string
    {
        return 'aereo';
    }

    public static function schema(): array
    {
        return [
            'width' => ['type' => 'int', 'label' => 'Largura', 'unit' => 'mm', 'min' => 150, 'max' => 1200, 'default' => null, 'dimension' => true],
            'height' => ['type' => 'int', 'label' => 'Altura', 'unit' => 'mm', 'min' => 200, 'max' => 1200, 'default' => null, 'dimension' => true],
            'depth' => ['type' => 'int', 'label' => 'Profundidade da caixa (sem portas)', 'unit' => 'mm', 'min' => 150, 'max' => 450, 'default' => null, 'dimension' => true],
            'elevation' => ['type' => 'int', 'label' => 'Altura do chão até a base (só para a visualização)', 'unit' => 'mm', 'min' => 0, 'max' => 2400, 'default' => 1500],
            'doors' => ['type' => 'int', 'label' => 'Portas', 'min' => 0, 'max' => 4, 'default' => 2],
            'shelves' => ['type' => 'int', 'label' => 'Prateleiras', 'min' => 0, 'max' => 4, 'default' => 1],
            'back_mode' => ['type' => 'enum', 'label' => 'Fundo', 'options' => ['groove', 'overlay'], 'default' => 'groove'],
        ];
    }

    public function build(Builder $b, array $p, int $ox): void
    {
        $this->r = $b->rules;
        [$W, $H, $D, $y0] = [$p['width'], $p['height'], $p['depth'], $p['elevation']];
        $t = $this->r->i('carcass_t');
        $iw = $W - 2 * $t;
        $g = $this->depthGeometry($p['back_mode'], $D);

        $side = $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox, $y0, $g['z0'], $t, $H, $g['dp']]);
        $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox + $W - $t, $y0, $g['z0'], $t, $H, $g['dp']]);
        $base = $b->part('Base', 'base', 'carcass', $iw, $g['dp'], $t, ['A1'], [$ox + $t, $y0, $g['z0'], $iw, $t, $g['dp']]);
        $top = $b->part('Tampo', 'top', 'carcass', $iw, $g['dp'], $t, ['A1'], [$ox + $t, $y0 + $H - $t, $g['z0'], $iw, $t, $g['dp']]);
        $b->fixed($base, $side, $g['dp'], 2);
        $b->fixed($top, $side, $g['dp'], 2);
        $this->back($b, $p['back_mode'], $ox, $W, $y0 + $t, $y0 + $H - $t, $y0, $y0 + $H, [$side, $base, $top]);
        $this->shelves($b, $p['shelves'], $ox + $t, $iw, $y0 + $t, $y0 + $H - $t, $g['innerZ'], $g['shelfDepth'], $side);
        $gap = $this->r->i('door_gap');
        $this->doors($b, $p['doors'], $ox, $W, $y0 + intdiv($gap, 2), $H - $gap, $g['z0'] + $g['dp'], [$side]);
        if ($p['doors'] > 2) {
            $b->warn('doors_need_divider', 'Com mais de duas portas, as portas do meio precisam de divisória ou de módulos separados.');
        }
        $b->hw('suporte_aereo', 1, 'um par de suportes de parede por módulo — conferir carga e tipo de parede (bucha) no local');
        $b->warn('wall_fixing', 'Aéreo: confirmar o tipo de parede (alvenaria, drywall) e a fixação na visita técnica.');
    }
}
