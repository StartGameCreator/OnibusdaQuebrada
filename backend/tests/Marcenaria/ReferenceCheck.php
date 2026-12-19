<?php

namespace Tests\Marcenaria;

/** Confere um resultado do motor contra as expectativas de reference_projects.php. Devolve a lista de falhas (vazia = passou). */
final class ReferenceCheck
{
    public static function check(array $res, array $expect): array
    {
        $fail = [];
        $codes = fn (string $k) => array_column($res[$k], 'code');
        foreach ($expect as $e) {
            switch ($e[0]) {
                case 'ok':
                    if (! $res['ok']) {
                        $fail[] = 'esperava sem erros, veio: '.implode('; ', array_column($res['errors'], 'message'));
                    }
                    break;
                case 'error':
                    if (! in_array($e[1], $codes('errors'), true)) {
                        $fail[] = "esperava erro {$e[1]}, veio [".implode(',', $codes('errors')).']';
                    }
                    break;
                case 'warning':
                    if (! in_array($e[1], $codes('warnings'), true)) {
                        $fail[] = "esperava aviso {$e[1]}, veio [".implode(',', $codes('warnings')).']';
                    }
                    break;
                case 'no_warning':
                    if (in_array($e[1], $codes('warnings'), true)) {
                        $fail[] = "não esperava aviso {$e[1]}";
                    }
                    break;
                case 'part':
                    [, $mod, $name, $l, $w, $t, $q] = $e;
                    $found = array_values(array_filter($res['components'], fn ($c) => $c['module'] === $mod && $c['name'] === $name && $c['length_mm'] === $l && $c['width_mm'] === $w && $c['thickness_mm'] === $t));
                    $qty = array_sum(array_column($found, 'quantity'));
                    if ($qty !== $q) {
                        $have = array_map(fn ($c) => "{$c['length_mm']}×{$c['width_mm']}×{$c['thickness_mm']} q{$c['quantity']}", array_filter($res['components'], fn ($c) => $c['module'] === $mod && $c['name'] === $name));
                        $fail[] = "peça {$name} {$l}×{$w}×{$t} no módulo {$mod}: esperava {$q}, veio {$qty} (há: ".implode(', ', $have).')';
                    }
                    break;
                case 'hw':
                    $qty = array_sum(array_map(fn ($h) => $h['key'] === $e[1] ? $h['quantity'] : 0, $res['hardware']));
                    if ($qty !== $e[2]) {
                        $fail[] = "ferragem {$e[1]}: esperava {$e[2]}, veio {$qty}";
                    }
                    break;
                case 'joint':
                    $qty = array_sum(array_map(fn ($j) => $j['joint'] === $e[1] ? $j['quantity'] : 0, $res['joints']));
                    if ($qty !== $e[2]) {
                        $fail[] = "ligação {$e[1]}: esperava {$e[2]}, veio {$qty}";
                    }
                    break;
                case 'pieces':
                    if ($res['totals']['pieces'] !== $e[1]) {
                        $fail[] = "peças: esperava {$e[1]}, veio {$res['totals']['pieces']}";
                    }
                    break;
                case 'area':
                    $v = $res['totals']['area_m2'][$e[1]] ?? null;
                    if ($v === null || abs($v - $e[2]) > 0.0005) {
                        $fail[] = "área {$e[1]}: esperava {$e[2]}, veio ".var_export($v, true);
                    }
                    break;
                case 'edge':
                    $v = $res['totals']['edge_m'][$e[1]] ?? null;
                    if ($v === null || abs($v - $e[2]) > 0.005) {
                        $fail[] = "fita {$e[1]}: esperava {$e[2]} m, veio ".var_export($v, true);
                    }
                    break;
                case 'overall':
                    $o = $res['overall'];
                    if ([$o['width'], $o['height'], $o['depth']] !== [$e[1], $e[2], $e[3]]) {
                        $fail[] = "dimensão total: esperava {$e[1]}×{$e[2]}×{$e[3]}, veio {$o['width']}×{$o['height']}×{$o['depth']}";
                    }
                    break;
                default:
                    $fail[] = "expectativa desconhecida {$e[0]}";
            }
        }

        return $fail;
    }
}
