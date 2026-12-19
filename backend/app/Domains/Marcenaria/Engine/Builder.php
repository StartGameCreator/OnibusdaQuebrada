<?php

namespace App\Domains\Marcenaria\Engine;

/**
 * Acumula peças, ferragens, ligações e avisos de forma determinística (mesma entrada → mesma saída, mesmo hash).
 * Peças idênticas do mesmo módulo viram uma linha com quantidade e várias posições.
 * Eixos: x = largura (esquerda→direita), y = altura (chão→cima), z = profundidade (fundo→frente). Tudo em mm.
 */
final class Builder
{
    private array $components = [];

    private array $byKey = [];

    private array $hardware = [];

    private array $moduleHardware = [];

    private array $joints = [];

    private array $warnings = [];

    private array $errors = [];

    public int $module = 0;

    public function __construct(public readonly Rules $rules) {}

    /**
     * @param  int  $a  dimensão no sentido do veio (quando houver)
     * @param  int  $b  outra dimensão
     * @param  list<string>  $edges  bordas com fita: A1/A2 (ao longo de $a), B1/B2 (ao longo de $b)
     * @param  array{0:int,1:int,2:int,3:int,4:int,5:int}  $box  x, y, z, sx, sy, sz
     */
    public function part(string $name, string $role, string $usage, int $a, int $b, int $t, array $edges, array $box): string
    {
        if ($a <= 0 || $b <= 0) {
            $this->error('part_invalid', "A peça \"{$name}\" ficou com medida zero ou negativa ({$a} × {$b} mm). Revise as medidas.");
            $a = max($a, 1);
            $b = max($b, 1);
        }
        $grain = $this->rules->i('grain') === 1 && in_array($usage, ['carcass', 'front'], true);
        $band = in_array($usage, ['front'], true) ? $this->rules->f('band_front') : $this->rules->f('band_carcass');
        $map = ['A1' => 'l1', 'A2' => 'l2', 'B1' => 'w1', 'B2' => 'w2'];
        if (! $grain && $b > $a) {
            [$a, $b] = [$b, $a];
            $map = ['A1' => 'w1', 'A2' => 'w2', 'B1' => 'l1', 'B2' => 'l2'];
        }
        $eb = ['l1' => 0, 'l2' => 0, 'w1' => 0, 'w2' => 0];
        foreach ($edges as $e) {
            $eb[$map[$e]] = $band;
        }
        $key = implode('|', [$this->module, $name, $role, $usage, $a, $b, $t, json_encode($eb)]);
        $place = ['x' => $box[0], 'y' => $box[1], 'z' => $box[2], 'sx' => $box[3], 'sy' => $box[4], 'sz' => $box[5]];
        if (isset($this->byKey[$key])) {
            $i = $this->byKey[$key];
            $this->components[$i]['quantity']++;
            $this->components[$i]['placements'][] = $place;

            return $this->components[$i]['code'];
        }
        $code = sprintf('P%02d', count($this->components) + 1);
        $this->byKey[$key] = count($this->components);
        $this->components[] = [
            'code' => $code, 'module' => $this->module, 'name' => $name, 'role' => $role, 'usage' => $usage,
            'length_mm' => $a, 'width_mm' => $b, 'thickness_mm' => $t, 'quantity' => 1,
            'grain' => $grain ? 'length' : 'none', 'edge_banding' => $eb, 'placements' => [$place],
        ];

        return $code;
    }

    public function hw(string $key, int $qty, string $rule, ?string $detail = null): void
    {
        if ($qty <= 0) {
            return;
        }
        $k = $key.($detail ? '|'.$detail : '');
        if (! isset($this->hardware[$k])) {
            $this->hardware[$k] = ['key' => $key, 'name' => Hardware::name($key).($detail ? " — {$detail}" : ''), 'category' => Hardware::category($key), 'quantity' => 0, 'rules' => []];
        }
        $this->hardware[$k]['quantity'] += $qty;
        $this->moduleHardware[$this->module][$key] = ($this->moduleHardware[$this->module][$key] ?? 0) + $qty;
        if (! in_array($rule, $this->hardware[$k]['rules'], true)) {
            $this->hardware[$k]['rules'][] = $rule;
        }
    }

    public function joint(string $a, string $b, string $joint, ?string $hardware, int $qty): void
    {
        $k = "{$a}|{$b}|{$joint}|{$hardware}";
        if (! isset($this->joints[$k])) {
            $this->joints[$k] = ['a' => $a, 'b' => $b, 'joint' => $joint, 'hardware' => $hardware, 'quantity' => 0];
        }
        $this->joints[$k]['quantity'] += $qty;
    }

    /** Ligação fixa caixa (minifix + cavilha), quantidade pela profundidade. */
    public function fixed(string $a, string $b, int $depth, int $times = 1): void
    {
        $n = Rules::pick(Rules::FIXINGS_BY_DEPTH, $depth) * $times;
        $this->joint($a, $b, 'minifix', 'minifix', $n);
        $this->joint($a, $b, 'cavilha', 'cavilha_8x30', $n);
        $this->hw('minifix', $n, 'minifix por ligação pela profundidade (até 400 mm: 2; até 600: 3; acima: 4)');
        $this->hw('cavilha_8x30', $n, 'uma cavilha ao lado de cada minifix');
    }

    public function warn(string $code, string $message): void
    {
        $this->warnings[] = ['code' => $code, 'module' => $this->module, 'message' => $message];
    }

    public function error(string $code, string $message): void
    {
        $this->errors[] = ['code' => $code, 'module' => $this->module, 'message' => $message];
    }

    public function hasErrors(): bool
    {
        return $this->errors !== [];
    }

    public function result(): array
    {
        $area = [];
        $edge = [];
        $sheetL = $this->rules->i('sheet_length');
        $sheetW = $this->rules->i('sheet_width');
        foreach ($this->components as $c) {
            $area[$c['usage'].'_'.$c['thickness_mm']] = ($area[$c['usage'].'_'.$c['thickness_mm']] ?? 0) + $c['length_mm'] * $c['width_mm'] * $c['quantity'];
            foreach ($c['edge_banding'] as $side => $th) {
                if ($th > 0) {
                    $len = str_starts_with($side, 'l') ? $c['length_mm'] : $c['width_mm'];
                    $k = number_format($th, 2, '.', '');
                    $edge[$k] = ($edge[$k] ?? 0) + $len * $c['quantity'];
                }
            }
            $fits = ($c['length_mm'] <= $sheetL && $c['width_mm'] <= $sheetW) || ($c['grain'] === 'none' && $c['length_mm'] <= $sheetW && $c['width_mm'] <= $sheetL);
            if (! $fits) {
                $this->warnings[] = ['code' => 'part_bigger_than_sheet', 'module' => $c['module'],
                    'message' => "{$c['code']} {$c['name']} ({$c['length_mm']} × {$c['width_mm']} mm) não cabe na chapa padrão {$sheetL} × {$sheetW} mm: dividir a peça ou usar chapa maior."];
            }
        }
        ksort($area);
        ksort($edge);
        $hardware = array_values($this->hardware);
        usort($hardware, fn ($x, $y) => [$x['category'], $x['name']] <=> [$y['category'], $y['name']]);

        return [
            'components' => $this->components,
            'hardware' => $hardware,
            'joints' => array_values($this->joints),
            'module_hardware' => $this->moduleHardware,
            'totals' => [
                'pieces' => array_sum(array_column($this->components, 'quantity')),
                'area_m2' => array_map(fn ($mm2) => round($mm2 / 1_000_000, 3), $area),
                'edge_m' => array_map(fn ($mm) => round($mm / 1000, 2), $edge),
            ],
            'warnings' => $this->warnings,
            'errors' => $this->errors,
        ];
    }
}
