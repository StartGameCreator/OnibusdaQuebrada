<?php

namespace App\Domains\Marcenaria\Engine\Modules;

use App\Domains\Marcenaria\Engine\Builder;
use App\Domains\Marcenaria\Engine\Rules;

/**
 * Base dos módulos paramétricos. Construção padrão: laterais passantes (do chão/base ao topo), base e tampo
 * entre as laterais, fundo em canal ("groove"), pregado atrás ("overlay") ou sem fundo ("none"), portas e
 * frentes sobrepostas (cobrem a caixa). A profundidade informada é a da CAIXA, sem portas.
 */
abstract class Module
{
    /** @return array<string, array{type: string, label: string, unit?: string, min?: int, max?: int, options?: list<string>, default: mixed, dimension?: bool}> */
    abstract public static function schema(): array;

    abstract public static function name(): string;

    abstract public static function category(): string;

    abstract public function build(Builder $b, array $p, int $ox): void;

    protected Rules $r;

    /** Geometria do fundo: profundidade das peças da caixa, início no eixo z e faixa útil das prateleiras. */
    protected function depthGeometry(string $mode, int $D): array
    {
        $tb = $this->r->i('back_t');
        $s = $this->r->i('back_setback');
        $rec = $this->r->i('shelf_front_recess');

        return match ($mode) {
            'groove' => ['dp' => $D, 'z0' => 0, 'innerZ' => $s + $tb, 'innerDepth' => $D - $s - $tb, 'shelfDepth' => $D - $s - $tb - $rec],
            'overlay' => ['dp' => $D - $tb, 'z0' => $tb, 'innerZ' => $tb, 'innerDepth' => $D - $tb, 'shelfDepth' => $D - $tb - $rec],
            default => ['dp' => $D, 'z0' => 0, 'innerZ' => 0, 'innerDepth' => $D, 'shelfDepth' => $D - $rec],
        };
    }

    /** Fundo do módulo. $y0/$y1: faixa vertical da caixa interna (face de cima da base até face de baixo do tampo). */
    protected function back(Builder $b, string $mode, int $ox, int $W, int $y0, int $y1, int $outerY0, int $outerY1, array $attach): ?string
    {
        if ($mode === 'none') {
            return null;
        }
        $t = $this->r->i('carcass_t');
        $tb = $this->r->i('back_t');
        if ($mode === 'groove') {
            $extra = 2 * ($this->r->i('groove_depth') - $this->r->i('back_clearance'));
            $w = $W - 2 * $t + $extra;
            $h = ($y1 - $y0) + $extra;
            $code = $b->part('Fundo', 'back', 'back', $h, $w, $tb, [], [$ox + $t - intdiv($extra, 2), $y0 - intdiv($extra, 2), $this->r->i('back_setback'), $w, $h, $tb]);
            foreach ($attach as $a) {
                $b->joint($code, $a, 'encaixe', null, 1);
            }

            return $code;
        }
        $in = $this->r->i('back_overlay_inset');
        $w = $W - 2 * $in;
        $h = ($outerY1 - $outerY0) - 2 * $in;
        $code = $b->part('Fundo', 'back', 'back', $h, $w, $tb, [], [$ox + $in, $outerY0 + $in, 0, $w, $h, $tb]);
        $n = (int) ceil(2 * ($w + $h) / Rules::BACK_NAIL_SPACING);
        $b->hw('parafuso_35x14', $n, 'fundo pregado: um parafuso a cada '.Rules::BACK_NAIL_SPACING.' mm do perímetro');
        if ($attach) {
            $b->joint($code, $attach[0], 'parafuso', 'parafuso_35x14', $n);
        }

        return $code;
    }

    /** Prateleiras reguláveis distribuídas por igual entre $yBottom e $yTop. */
    protected function shelves(Builder $b, int $count, int $x, int $width, int $yBottom, int $yTop, int $z, int $depth, string $attach): void
    {
        if ($count <= 0) {
            return;
        }
        $t = $this->r->i('carcass_t');
        $w = $width - $this->r->i('shelf_clearance');
        $free = ($yTop - $yBottom) - $count * $t;
        if ($free < ($count + 1) * 80) {
            $b->error('shelves_too_many', "Não cabem {$count} prateleiras neste vão (sobram ".max($free, 0).' mm). Reduza a quantidade.');

            return;
        }
        $step = intdiv($free, $count + 1);
        for ($i = 0; $i < $count; $i++) {
            $y = $yBottom + ($i + 1) * $step + $i * $t;
            $code = $b->part('Prateleira', 'shelf', 'carcass', $w, $depth, $t, ['A1'], [$x + intdiv($width - $w, 2), $y, $z, $w, $t, $depth]);
            $b->joint($code, $attach, 'suporte', 'suporte_prateleira', 4);
        }
        $b->hw('suporte_prateleira', 4 * $count, 'quatro suportes por prateleira regulável');
        if ($w > $this->r->shelfSpanMax($t)) {
            $b->warn('shelf_span', "Prateleira de {$w} mm em chapa de {$t} mm passa do vão recomendado (".$this->r->shelfSpanMax($t).' mm) e pode envergar com peso: use divisória, reforço ou chapa mais grossa.');
        }
    }

    /** Portas de abrir sobrepostas, lado a lado, ocupando a largura $W a partir de $y0 com altura $h. */
    protected function doors(Builder $b, int $n, int $ox, int $W, int $y0, int $h, int $zFront, array $sideCodes): void
    {
        if ($n <= 0) {
            return;
        }
        $gap = $this->r->i('door_gap');
        $ft = $this->r->i('front_t');
        $dw = intdiv($W - $n * $gap, $n);
        $hinges = Rules::pick(Rules::HINGES_BY_HEIGHT, $h);
        if ($hinges === null) {
            $b->error('door_too_tall', "Porta de {$h} mm de altura passa do limite deste motor (2400 mm). Divida a porta.");

            return;
        }
        if ($dw < $this->r->i('door_min_width')) {
            $b->error('door_too_narrow', "Cada porta ficaria com {$dw} mm de largura (mínimo ".$this->r->i('door_min_width').' mm). Use menos portas.');
        }
        if ($dw > $this->r->i('door_max_width')) {
            $b->warn('door_wide', "Porta de {$dw} mm de largura passa de ".$this->r->i('door_max_width').' mm: confira peso e dobradiças com o fabricante ou use mais portas.');
        }
        for ($i = 0; $i < $n; $i++) {
            $x = $ox + intdiv($gap, 2) + $i * ($dw + $gap);
            $code = $b->part('Porta', 'door', 'front', $h, $dw, $ft, ['A1', 'A2', 'B1', 'B2'], [$x, $y0, $zFront, $dw, $h, $ft]);
            $side = $sideCodes[$i % max(count($sideCodes), 1)] ?? $sideCodes[0];
            $b->joint($code, $side, 'dobradica', 'dobradica_35', $hinges);
        }
        $b->hw('dobradica_35', $hinges * $n, 'dobradiças pela altura da porta (até 900 mm: 2; 1500: 3; 2000: 4; 2400: 5) — regra prática, conferir no catálogo do fabricante');
        $b->hw('puxador', $n, 'um puxador por porta');
    }

    /**
     * Gavetas com frente sobreposta e caixa em MDF sobre corrediça telescópica.
     * $fronts: lista de alturas das frentes de baixo para cima; $y0 = base da primeira frente.
     */
    protected function drawers(Builder $b, array $fronts, int $ox, int $W, int $innerW, int $y0, int $zFront, int $innerZ, int $innerDepth, string $sideCode): void
    {
        if (! $fronts) {
            return;
        }
        $gap = $this->r->i('door_gap');
        $ft = $this->r->i('front_t');
        $t = $this->r->i('carcass_t');
        $ds = $this->r->i('drawer_side_t');
        $bt = $this->r->i('drawer_bottom_t');
        $sc = $this->r->i('slide_side_clearance');
        $avail = $innerDepth - $this->r->i('drawer_rear_clearance');
        $slide = null;
        foreach (Rules::SLIDE_LENGTHS as $len) {
            if ($len <= $avail) {
                $slide = $len;
            }
        }
        if ($slide === null) {
            $b->error('drawer_no_slide', "Profundidade interna de {$innerDepth} mm não comporta corrediça (mínimo ".(Rules::SLIDE_LENGTHS[0] + $this->r->i('drawer_rear_clearance')).' mm).');

            return;
        }
        $bw = $innerW - 2 * $sc;
        $fw = $W - $gap;
        $y = $y0;
        foreach ($fronts as $fh) {
            $front = $b->part('Frente de gaveta', 'drawer_front', 'front', $fw, $fh, $ft, ['A1', 'A2', 'B1', 'B2'], [$ox + intdiv($gap, 2), $y, $zFront, $fw, $fh, $ft]);
            $bh = $fh - $this->r->i('drawer_box_reduction');
            if ($bh < 60) {
                $b->error('drawer_too_low', "Frente de gaveta de {$fh} mm deixa a caixa com {$bh} mm (mínimo 60 mm).");
                $y += $fh + $gap;

                continue;
            }
            $by = $y + 20;
            $bx = $ox + $t + $sc;
            $bz = $innerZ + ($innerDepth - $slide);
            $side = $b->part('Lateral de gaveta', 'drawer_side', 'drawer', $slide, $bh, $ds, ['A1'], [$bx, $by, $bz, $ds, $bh, $slide]);
            $b->part('Lateral de gaveta', 'drawer_side', 'drawer', $slide, $bh, $ds, ['A1'], [$bx + $bw - $ds, $by, $bz, $ds, $bh, $slide]);
            $inner = $bw - 2 * $ds;
            $fr = $b->part('Contrafrente de gaveta', 'drawer_back', 'drawer', $inner, $bh, $ds, ['A1'], [$bx + $ds, $by, $bz + $slide - $ds, $inner, $bh, $ds]);
            $b->part('Contrafrente de gaveta', 'drawer_back', 'drawer', $inner, $bh, $ds, ['A1'], [$bx + $ds, $by, $bz, $inner, $bh, $ds]);
            $bottom = $b->part('Fundo de gaveta', 'drawer_bottom', 'drawer_bottom', $slide, $bw, $bt, [], [$bx, $by - $bt, $bz, $bw, $bt, $slide]);
            $b->joint($side, $fr, 'parafuso', 'parafuso_4x40', 8);
            $b->joint($bottom, $side, 'parafuso', 'parafuso_35x14', (int) ceil(2 * ($slide + $bw) / Rules::BACK_NAIL_SPACING));
            $b->joint($front, $fr, 'parafuso', 'parafuso_4x40', 4);
            $b->joint($side, $sideCode, 'corredica', 'corredica_telescopica', 1);
            $b->hw('parafuso_4x40', 12, 'caixa de gaveta: 8 parafusos na caixa + 4 na frente');
            $b->hw('parafuso_35x14', (int) ceil(2 * ($slide + $bw) / Rules::BACK_NAIL_SPACING), 'fundo da gaveta parafusado por baixo');
            $b->hw('corredica_telescopica', 1, 'um par por gaveta, maior comprimento comercial que cabe na profundidade interna', "{$slide} mm");
            $b->hw('puxador', 1, 'um puxador por gaveta');
            $y += $fh + $gap;
        }
    }

    /** Divide $total em $n partes inteiras; a sobra vai para a última (determinístico). */
    protected static function split(int $total, int $n): array
    {
        $base = intdiv($total, $n);
        $out = array_fill(0, $n, $base);
        $out[$n - 1] += $total - $base * $n;

        return $out;
    }
}
