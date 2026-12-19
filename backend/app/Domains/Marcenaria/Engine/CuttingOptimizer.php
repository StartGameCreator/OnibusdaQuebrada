<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Plano de corte 2D (ADR-065), PHP puro e determinístico.
 *  - maxrects: MaxRects com "Best Short Side Fit" — melhor aproveitamento, cortes livres (CNC/seccionadora com programação).
 *  - guillotine: guilhotina com "Best Area Fit" e divisão pelo eixo menor — todo corte atravessa a peça de lado a lado
 *    (esquadrejadeira); devolve a sequência de cortes.
 * Medidas em mm. x = comprimento da chapa, y = largura. A serra (kerf) entra como folga entre peças; o refilo (trim)
 * é descontado em volta da chapa nova (retalhos já vêm refilados). Peça com veio não gira quando a chapa tem veio.
 */
final class CuttingOptimizer
{
    public const DEFAULTS = ['algorithm' => 'maxrects', 'kerf' => 4, 'trim' => 10, 'min_leftover_length' => 300, 'min_leftover_width' => 100, 'allow_rotation' => true];

    /**
     * @param  list<array{code: string, name?: string, length: int, width: int, quantity: int, grain?: string}>  $pieces  comprimento no sentido do veio
     * @param  array{length: int, width: int, grain?: bool}  $sheet
     * @param  list<array{id: int|string, length: int, width: int}>  $offcuts  retalhos disponíveis do mesmo material (usados antes de abrir chapa nova)
     */
    public function optimize(array $pieces, array $sheet, array $opt = [], array $offcuts = []): array
    {
        $o = array_merge(self::DEFAULTS, array_intersect_key($opt, self::DEFAULTS));
        $algo = $o['algorithm'] === 'guillotine' ? 'guillotine' : 'maxrects';
        $scores = $algo === 'guillotine' ? ['baf', 'bssf'] : ['bssf', 'blsf', 'baf', 'bl'];
        $splits = $algo === 'guillotine' ? ['sas', 'las'] : ['-'];
        $best = null;
        $bestKey = null;
        $n = 0;
        // Várias heurísticas determinísticas; fica a de menos chapas novas, depois menos perda, depois maior retalho
        foreach (['prefer', 'free'] as $rot) {
            foreach (['maxside', 'area', 'length', 'width'] as $sort) {
                foreach ($scores as $score) {
                    foreach ($splits as $split) {
                        $res = $this->run($pieces, $sheet, $o, $offcuts, ['rot' => $rot, 'sort' => $sort, 'score' => $score, 'split' => $split]);
                        $maxLeft = 0;
                        foreach ($res['sheets'] as $sh) {
                            foreach ($sh['leftovers'] as $l) {
                                $maxLeft = max($maxLeft, $l['length'] * $l['width']);
                            }
                        }
                        $key = [count($res['errors']), $res['totals']['sheets'], -$res['totals']['offcuts_used'], $res['totals']['waste_area_mm2'], -$maxLeft, $n++];
                        if ($bestKey === null || $key < $bestKey) {
                            [$best, $bestKey] = [$res, $key];
                        }
                    }
                }
            }
        }
        $best['heuristic'] = $best['variant'];
        unset($best['variant']);

        return $best;
    }

    private function run(array $pieces, array $sheet, array $o, array $offcuts, array $v): array
    {
        $algo = $o['algorithm'] === 'guillotine' ? 'guillotine' : 'maxrects';
        $k = max(0, (int) $o['kerf']);
        $trim = max(0, (int) $o['trim']);
        $sheetGrain = (bool) ($sheet['grain'] ?? false);
        $errors = [];

        // Instâncias em ordem determinística: maior lado, área, código
        $items = [];
        foreach ($pieces as $p) {
            for ($i = 1; $i <= (int) $p['quantity']; $i++) {
                $items[] = ['code' => $p['code'], 'name' => $p['name'] ?? $p['code'], 'i' => $i, 'of' => (int) $p['quantity'], 'l' => (int) $p['length'], 'w' => (int) $p['width'],
                    'rot' => (bool) $o['allow_rotation'] && ! ($sheetGrain && ($p['grain'] ?? 'none') === 'length')];
            }
        }
        $primary = fn ($x) => match ($v['sort']) {
            'area' => $x['l'] * $x['w'], 'length' => $x['l'], 'width' => $x['w'], default => max($x['l'], $x['w'])
        };
        usort($items, fn ($a, $b) => [$primary($b), $b['l'] * $b['w'], max($b['l'], $b['w']), $a['code'], $a['i']] <=> [$primary($a), $a['l'] * $a['w'], max($a['l'], $a['w']), $b['code'], $b['i']]);

        $bins = [];
        $usedOffcuts = [];
        $mkBin = function (string $source, $id, int $L, int $W, int $t) use ($algo, $k, $v) {
            $uL = $L - 2 * $t + $k;
            $uW = $W - 2 * $t + $k;

            return ['source' => $source, 'offcut_id' => $id, 'length' => $L, 'width' => $W, 'trim' => $t, 'free' => $uL > $k && $uW > $k ? [[$t, $t, $uL, $uW]] : [],
                'placements' => [], 'cuts' => [], 'algo' => $algo, 'v' => $v];
        };
        $offs = $offcuts;
        usort($offs, fn ($a, $b) => [$a['length'] * $a['width'], (string) $a['id']] <=> [$b['length'] * $b['width'], (string) $b['id']]);
        foreach ($offs as $oc) {
            $bins[] = $mkBin('offcut', $oc['id'], (int) $oc['length'], (int) $oc['width'], 0);
        }

        $SL = (int) $sheet['length'];
        $SW = (int) $sheet['width'];
        foreach ($items as $it) {
            $fitsSheet = ($it['l'] <= $SL - 2 * $trim && $it['w'] <= $SW - 2 * $trim) || ($it['rot'] && $it['w'] <= $SL - 2 * $trim && $it['l'] <= $SW - 2 * $trim);
            $placed = false;
            foreach ($bins as $bi => $bin) {
                if ($this->place($bins[$bi], $it, $k)) {
                    $placed = true;
                    break;
                }
            }
            if (! $placed) {
                if (! $fitsSheet) {
                    $errors[] = ['code' => 'piece_too_big', 'piece' => $it['code'], 'message' => "Peça {$it['code']} ({$it['l']} × {$it['w']} mm) não cabe na chapa {$SL} × {$SW} mm descontado o refilo".($it['rot'] ? '' : ' (o veio impede girar)').'.'];

                    continue;
                }
                $bins[] = $mkBin('sheet', null, $SL, $SW, $trim);
                if ($trim > 0 && $algo === 'guillotine') {
                    $n = count($bins) - 1;
                    $bins[$n]['cuts'] = [['dir' => 'x', 'pos' => $trim, 'from' => 0, 'len' => $SW, 'kind' => 'refilo'], ['dir' => 'y', 'pos' => $trim, 'from' => 0, 'len' => $SL, 'kind' => 'refilo']];
                }
                $this->place($bins[count($bins) - 1], $it, $k);
            }
        }

        // Resultado por chapa/retalho usado
        $out = [];
        $tot = ['sheets' => 0, 'offcuts_used' => 0, 'pieces' => 0, 'sheet_area_mm2' => 0, 'offcut_area_mm2' => 0, 'used_area_mm2' => 0, 'leftover_area_mm2' => 0];
        $n = 0;
        foreach ($bins as $b) {
            if (! $b['placements']) {
                continue;
            }
            $n++;
            $area = $b['length'] * $b['width'];
            $used = array_sum(array_map(fn ($p) => $p['length'] * $p['width'], $b['placements']));
            $left = $this->leftovers($b, $k, (int) $o['min_leftover_length'], (int) $o['min_leftover_width']);
            $leftArea = array_sum(array_map(fn ($r) => $r['length'] * $r['width'], $left));
            $b['source'] === 'sheet' ? $tot['sheets']++ : $tot['offcuts_used']++;
            $tot[$b['source'] === 'sheet' ? 'sheet_area_mm2' : 'offcut_area_mm2'] += $area;
            $tot['used_area_mm2'] += $used;
            $tot['leftover_area_mm2'] += $leftArea;
            $tot['pieces'] += count($b['placements']);
            if ($b['source'] === 'offcut') {
                $usedOffcuts[] = $b['offcut_id'];
            }
            $out[] = ['index' => $n, 'source' => $b['source'], 'offcut_id' => $b['offcut_id'], 'length' => $b['length'], 'width' => $b['width'],
                'placements' => $b['placements'], 'cuts' => $algo === 'guillotine' ? $b['cuts'] : [], 'leftovers' => $left,
                'used_area_mm2' => $used, 'waste_area_mm2' => $area - $used - $leftArea, 'utilization' => round($used / $area * 100, 2)];
        }
        $gross = $tot['sheet_area_mm2'] + $tot['offcut_area_mm2'];
        $tot['utilization'] = $gross ? round($tot['used_area_mm2'] / $gross * 100, 2) : 0;
        $tot['waste_area_mm2'] = $gross - $tot['used_area_mm2'] - $tot['leftover_area_mm2'];

        return ['variant' => "{$v['rot']}/{$v['sort']}/{$v['score']}/{$v['split']}", 'algorithm' => $algo, 'kerf' => $k, 'trim' => $trim, 'sheet' => ['length' => $SL, 'width' => $SW, 'grain' => $sheetGrain],
            'sheets' => $out, 'totals' => $tot, 'offcuts_used' => $usedOffcuts, 'errors' => $errors, 'ok' => $errors === []];
    }

    /** Tenta colocar a peça na chapa; devolve false se não couber. */
    private function place(array &$bin, array $it, int $k): bool
    {
        $v = $bin['v'];
        $best = null;
        $orients = $it['rot'] ? [false, true] : [false];
        if ($v['rot'] === 'prefer' && $it['rot']) {
            // tenta sem girar em todos os espaços; só gira se não couber de jeito nenhum
            $fitsStraight = false;
            foreach ($bin['free'] as [, , $fl, $fw]) {
                if ($fl >= $it['l'] + $k && $fw >= $it['w'] + $k) {
                    $fitsStraight = true;
                    break;
                }
            }
            $orients = $fitsStraight ? [false] : [true];
        }
        foreach ($bin['free'] as $fi => [$fx, $fy, $fl, $fw]) {
            foreach ($orients as $rot) {
                $pl = ($rot ? $it['w'] : $it['l']) + $k;
                $pw = ($rot ? $it['l'] : $it['w']) + $k;
                if ($pl > $fl || $pw > $fw) {
                    continue;
                }
                $short = min($fl - $pl, $fw - $pw);
                $long = max($fl - $pl, $fw - $pw);
                $area = $fl * $fw - $pl * $pw;
                $score = match ($v['score']) {
                    'baf' => [$area, $short, $fy, $fx],
                    'blsf' => [$long, $short, $fy, $fx],
                    'bl' => [$fy + $pw, $fx, $short],
                    default => [$short, $long, $fy, $fx],
                };
                if ($best === null || $score < $best['score']) {
                    $best = ['score' => $score, 'fi' => $fi, 'x' => $fx, 'y' => $fy, 'pl' => $pl, 'pw' => $pw, 'rot' => $rot];
                }
            }
        }
        if ($best === null) {
            return false;
        }
        $bin['placements'][] = ['code' => $it['code'], 'name' => $it['name'], 'i' => $it['i'], 'of' => $it['of'], 'x' => $best['x'], 'y' => $best['y'],
            'length' => $best['pl'] - $k, 'width' => $best['pw'] - $k, 'rotated' => $best['rot']];
        $r = [$best['x'], $best['y'], $best['pl'], $best['pw']];
        $bin['algo'] === 'guillotine' ? $this->splitGuillotine($bin, $best['fi'], $r, $k) : $this->splitMaxRects($bin, $r);

        return true;
    }

    private function splitGuillotine(array &$bin, int $fi, array $r, int $k): void
    {
        [$fx, $fy, $fl, $fw] = $bin['free'][$fi];
        [, , $rl, $rw] = $r;
        array_splice($bin['free'], $fi, 1);
        $remL = $fl - $rl;
        $remW = $fw - $rw;
        $horizontalFirst = $bin['v']['split'] === 'las' ? $remL >= $remW : $remL < $remW;
        if ($horizontalFirst) {
            // corte longo ao longo de x (atravessa o retângulo livre), depois corte curto
            if ($remW > 0) {
                $bin['free'][] = [$fx, $fy + $rw, $fl, $remW];
                $bin['cuts'][] = ['dir' => 'y', 'pos' => $fy + $rw - $k, 'from' => $fx, 'len' => $fl - $k, 'kind' => 'corte'];
            }
            if ($remL > 0) {
                $bin['free'][] = [$fx + $rl, $fy, $remL, $rw];
                $bin['cuts'][] = ['dir' => 'x', 'pos' => $fx + $rl - $k, 'from' => $fy, 'len' => $rw - $k, 'kind' => 'corte'];
            }
        } else {
            if ($remL > 0) {
                $bin['free'][] = [$fx + $rl, $fy, $remL, $fw];
                $bin['cuts'][] = ['dir' => 'x', 'pos' => $fx + $rl - $k, 'from' => $fy, 'len' => $fw - $k, 'kind' => 'corte'];
            }
            if ($remW > 0) {
                $bin['free'][] = [$fx, $fy + $rw, $rl, $remW];
                $bin['cuts'][] = ['dir' => 'y', 'pos' => $fy + $rw - $k, 'from' => $fx, 'len' => $rl - $k, 'kind' => 'corte'];
            }
        }
    }

    private function splitMaxRects(array &$bin, array $r): void
    {
        [$rx, $ry, $rl, $rw] = $r;
        $new = [];
        foreach ($bin['free'] as [$fx, $fy, $fl, $fw]) {
            if ($rx >= $fx + $fl || $rx + $rl <= $fx || $ry >= $fy + $fw || $ry + $rw <= $fy) {
                $new[] = [$fx, $fy, $fl, $fw];

                continue;
            }
            if ($rx > $fx) {
                $new[] = [$fx, $fy, $rx - $fx, $fw];
            }
            if ($rx + $rl < $fx + $fl) {
                $new[] = [$rx + $rl, $fy, $fx + $fl - ($rx + $rl), $fw];
            }
            if ($ry > $fy) {
                $new[] = [$fx, $fy, $fl, $ry - $fy];
            }
            if ($ry + $rw < $fy + $fw) {
                $new[] = [$fx, $ry + $rw, $fl, $fy + $fw - ($ry + $rw)];
            }
        }
        // remove retângulos contidos em outros (e duplicados), mantendo a ordem determinística
        $keep = [];
        foreach ($new as $i => $a) {
            $contained = false;
            foreach ($new as $j => $b) {
                if ($i !== $j && $a[0] >= $b[0] && $a[1] >= $b[1] && $a[0] + $a[2] <= $b[0] + $b[2] && $a[1] + $a[3] <= $b[1] + $b[3] && ($a !== $b || $j < $i)) {
                    $contained = true;
                    break;
                }
            }
            if (! $contained) {
                $keep[] = $a;
            }
        }
        $bin['free'] = $keep;
    }

    /** Sobras reaproveitáveis: retângulos livres sem sobreposição, maiores que o mínimo (medidas reais, sem a folga da serra). */
    private function leftovers(array $bin, int $k, int $minL, int $minW): array
    {
        $free = $bin['free'];
        usort($free, fn ($a, $b) => [$b[2] * $b[3], $a[1], $a[0]] <=> [$a[2] * $a[3], $b[1], $b[0]]);
        $chosen = [];
        foreach ($free as [$x, $y, $l, $w]) {
            $l -= $k;
            $w -= $k;
            $big = max($l, $w);
            $small = min($l, $w);
            if ($big < $minL || $small < $minW) {
                continue;
            }
            foreach ($chosen as $c) {
                if (! ($x >= $c['x'] + $c['length'] || $x + $l <= $c['x'] || $y >= $c['y'] + $c['width'] || $y + $w <= $c['y'])) {
                    continue 2;
                }
            }
            $chosen[] = ['x' => $x, 'y' => $y, 'length' => $l, 'width' => $w];
        }

        return $chosen;
    }
}
