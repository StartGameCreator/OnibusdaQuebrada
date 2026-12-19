<?php

namespace App\Domains\Marcenaria\Engine\Modules;

use App\Domains\Marcenaria\Engine\Builder;
use App\Domains\Marcenaria\Engine\Rules;

/** Balcão (armário inferior de cozinha/banheiro): caixa sobre pés, travessas no lugar do tampo (recebe a bancada), portas e/ou gavetas. */
final class BaseCabinet extends Module
{
    public static function name(): string
    {
        return 'Balcão';
    }

    public static function category(): string
    {
        return 'balcao';
    }

    public static function schema(): array
    {
        return [
            'width' => ['type' => 'int', 'label' => 'Largura', 'unit' => 'mm', 'min' => 150, 'max' => 1200, 'default' => null, 'dimension' => true],
            'height' => ['type' => 'int', 'label' => 'Altura da caixa (sem pés)', 'unit' => 'mm', 'min' => 300, 'max' => 1000, 'default' => null, 'dimension' => true],
            'depth' => ['type' => 'int', 'label' => 'Profundidade da caixa (sem portas)', 'unit' => 'mm', 'min' => 250, 'max' => 650, 'default' => null, 'dimension' => true],
            'feet_height' => ['type' => 'int', 'label' => 'Altura dos pés', 'unit' => 'mm', 'min' => 0, 'max' => 200, 'default' => 100],
            'doors' => ['type' => 'int', 'label' => 'Portas', 'min' => 0, 'max' => 4, 'default' => 2],
            'drawers' => ['type' => 'int', 'label' => 'Gavetas', 'min' => 0, 'max' => 6, 'default' => 0],
            'shelves' => ['type' => 'int', 'label' => 'Prateleiras', 'min' => 0, 'max' => 4, 'default' => 1],
            'back_mode' => ['type' => 'enum', 'label' => 'Fundo', 'options' => ['overlay', 'none'], 'default' => 'overlay'],
        ];
    }

    public function build(Builder $b, array $p, int $ox): void
    {
        $this->r = $b->rules;
        [$W, $H, $D, $fh] = [$p['width'], $p['height'], $p['depth'], $p['feet_height']];
        $t = $this->r->i('carcass_t');
        $iw = $W - 2 * $t;
        $g = $this->depthGeometry($p['back_mode'], $D);
        $rw = $this->r->i('rail_width');

        $side = $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox, $fh, $g['z0'], $t, $H, $g['dp']]);
        $b->part('Lateral', 'side', 'carcass', $H, $g['dp'], $t, ['A1'], [$ox + $W - $t, $fh, $g['z0'], $t, $H, $g['dp']]);
        $base = $b->part('Base', 'base', 'carcass', $iw, $g['dp'], $t, ['A1'], [$ox + $t, $fh, $g['z0'], $iw, $t, $g['dp']]);
        $front = $b->part('Travessa dianteira', 'rail', 'carcass', $iw, $rw, $t, ['A1'], [$ox + $t, $fh + $H - $t, $g['z0'] + $g['dp'] - $rw, $iw, $t, $rw]);
        $rear = $b->part('Travessa traseira', 'rail', 'carcass', $iw, $rw, $t, [], [$ox + $t, $fh + $H - $t, $g['z0'], $iw, $t, $rw]);
        $b->fixed($base, $side, $g['dp'], 2);
        $b->fixed($front, $side, $rw, 2);
        $b->fixed($rear, $side, $rw, 2);
        $this->back($b, $p['back_mode'], $ox, $W, $fh + $t, $fh + $H - $t, $fh, $fh + $H, [$side, $base]);

        // Frentes: gavetas em cima, portas embaixo
        $gap = $this->r->i('door_gap');
        $zf = $g['z0'] + $g['dp'];
        $m = $p['drawers'];
        $n = $p['doors'];
        $fronts = [];
        $doorH = 0;
        if ($m > 0 && $n > 0) {
            $dfh = $this->r->i('drawer_front_height');
            $fronts = array_fill(0, $m, $dfh);
            $doorH = $H - $m * $dfh - $gap * ($m + 1);
        } elseif ($m > 0) {
            $fronts = array_reverse(self::split($H - $m * $gap, $m));
        } elseif ($n > 0) {
            $doorH = $H - $gap;
        }
        if ($n > 0 && $doorH < 200) {
            $b->error('door_too_low', "Sobram {$doorH} mm para as portas abaixo das gavetas. Use menos gavetas ou caixa mais alta.");
        } elseif ($n > 0) {
            $this->doors($b, $n, $ox, $W, $fh + intdiv($gap, 2), $doorH, $zf, [$side]);
            if ($n > 2) {
                $b->warn('doors_need_divider', 'Com mais de duas portas, as portas do meio precisam de divisória ou de módulos separados para fixar as dobradiças.');
            }
        }
        if ($fronts) {
            $y0 = $n > 0 ? $fh + intdiv($gap, 2) + $doorH + $gap : $fh + intdiv($gap, 2);
            $this->drawers($b, $fronts, $ox, $W, $iw, $y0, $zf, $g['innerZ'], $g['innerDepth'], $side);
        }
        if ($p['shelves'] > 0 && $m > 0 && $n === 0) {
            $b->warn('shelves_behind_drawers', 'Prateleiras atrás de gavetas foram ignoradas.');
        } else {
            $shelfTop = $n > 0 && $m > 0 ? $fh + $doorH : $fh + $H - $t;
            $this->shelves($b, $p['shelves'], $ox + $t, $iw, $fh + $t, $shelfTop, $g['innerZ'], $g['shelfDepth'], $side);
        }

        if ($fh > 0) {
            $b->hw('pe_nivelador', Rules::pick(Rules::FEET_BY_WIDTH, $W), 'pés niveladores pela largura (até 1000 mm: 4; acima: 6)', "{$fh} mm");
        } else {
            $b->warn('no_feet', 'Balcão sem pés: prever base/rodapé de apoio no local.');
        }
    }
}
