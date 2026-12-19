<?php

namespace App\Domains\Marcenaria\Engine;

use App\Domains\Marcenaria\Engine\Modules\BaseCabinet;
use App\Domains\Marcenaria\Engine\Modules\Bookcase;
use App\Domains\Marcenaria\Engine\Modules\Module;
use App\Domains\Marcenaria\Engine\Modules\WallCabinet;
use App\Domains\Marcenaria\Engine\Modules\Wardrobe;

/**
 * Motor paramétrico determinístico (ADR-064). Entrada: módulos com modelo + parâmetros (mm) e regras da marcenaria.
 * Saída: peças com medidas finais, fita de borda e posição 3D, ferragens com a regra que gerou cada quantidade,
 * ligações (grafo de montagem), totais, avisos, erros e um hash da geometria.
 *
 * Nunca completa medida que não foi informada: largura, altura e profundidade são obrigatórias; só parâmetros
 * construtivos têm padrão, e o resultado diz quais vieram do padrão.
 * PHP puro (sem Laravel), para rodar nos testes e no self-test sem framework.
 */
final class ParametricEngine
{
    public const VERSION = '1.0.0';

    /** @var array<string, class-string<Module>> */
    public const TEMPLATES = [
        'base_cabinet' => BaseCabinet::class,
        'wall_cabinet' => WallCabinet::class,
        'wardrobe' => Wardrobe::class,
        'bookcase' => Bookcase::class,
    ];

    /** Biblioteca para a interface e para o seeder de mc_furniture_templates. */
    public static function library(): array
    {
        $out = [];
        foreach (self::TEMPLATES as $key => $cls) {
            $out[] = ['engine_key' => $key, 'name' => $cls::name(), 'category' => $cls::category(), 'parameters' => $cls::schema()];
        }

        return $out;
    }

    /**
     * @param  list<array{template: string, label?: string, params: array<string, mixed>}>  $modules  lado a lado, da esquerda para a direita
     * @param  array<string, mixed>  $rules  personalização das regras (Rules::DEFAULTS)
     */
    public function build(array $modules, array $rules = []): array
    {
        $errors = [];
        try {
            $r = new Rules($rules);
        } catch (EngineError $e) {
            return $this->finish(['modules' => [], 'components' => [], 'hardware' => [], 'joints' => [], 'totals' => ['pieces' => 0, 'area_m2' => [], 'edge_m' => []],
                'warnings' => [], 'errors' => [['code' => $e->key, 'module' => 0, 'message' => $e->getMessage()]]], Rules::DEFAULTS);
        }
        if ($modules === []) {
            $errors[] = ['code' => 'no_modules', 'module' => 0, 'message' => 'Adicione pelo menos um módulo.'];
        }
        if (count($modules) > 40) {
            $errors[] = ['code' => 'too_many_modules', 'module' => 0, 'message' => 'Máximo de 40 módulos por projeto.'];
            $modules = array_slice($modules, 0, 40);
        }

        $b = new Builder($r);
        $normalized = [];
        $ox = 0;
        foreach (array_values($modules) as $i => $m) {
            $idx = $i + 1;
            $b->module = $idx;
            $cls = self::TEMPLATES[$m['template'] ?? ''] ?? null;
            if (! $cls) {
                $errors[] = ['code' => 'template_unknown', 'module' => $idx, 'message' => "Módulo {$idx}: modelo desconhecido \"".($m['template'] ?? '').'".'];

                continue;
            }
            [$params, $origin, $errs] = $this->params($cls::schema(), (array) ($m['params'] ?? []), $idx);
            $label = trim((string) ($m['label'] ?? '')) ?: $cls::name().' '.$idx;
            $normalized[] = ['index' => $idx, 'template' => $m['template'], 'label' => mb_substr($label, 0, 80), 'x' => $ox,
                'width' => $params['width'] ?? null, 'height' => $params['height'] ?? null, 'depth' => $params['depth'] ?? null, 'params' => $params, 'origin' => $origin];
            if ($errs) {
                array_push($errors, ...$errs);

                continue;
            }
            (new $cls)->build($b, $params, $ox);
            $ox += $params['width'];
        }

        $res = $b->result();
        $res['errors'] = array_merge($errors, $res['errors']);
        $res['modules'] = $normalized;

        return $this->finish($res, $r->v);
    }

    /** Valida e completa os parâmetros pelo esquema. Medidas (dimension) nunca recebem padrão. */
    private function params(array $schema, array $given, int $idx): array
    {
        $out = [];
        $origin = [];
        $errs = [];
        foreach ($given as $k => $_) {
            if (! isset($schema[$k])) {
                $errs[] = ['code' => 'param_unknown', 'module' => $idx, 'message' => "Módulo {$idx}: parâmetro desconhecido \"{$k}\"."];
            }
        }
        foreach ($schema as $k => $s) {
            $has = array_key_exists($k, $given) && $given[$k] !== null && $given[$k] !== '';
            if (! $has) {
                if ($s['default'] === null) {
                    $errs[] = ['code' => 'missing_dimension', 'module' => $idx, 'param' => $k,
                        'message' => "Módulo {$idx}: informe {$s['label']}".(isset($s['unit']) ? " ({$s['unit']})" : '').'. O sistema não completa medidas.'];

                    continue;
                }
                $out[$k] = $s['default'];
                $origin[$k] = 'default';

                continue;
            }
            $v = $given[$k];
            if ($s['type'] === 'int') {
                if (! is_numeric($v) || (float) $v != (int) $v) {
                    $errs[] = ['code' => 'param_invalid', 'module' => $idx, 'param' => $k, 'message' => "Módulo {$idx}: {$s['label']} precisa ser número inteiro".(isset($s['unit']) ? " em {$s['unit']}" : '').'.'];

                    continue;
                }
                $v = (int) $v;
                if ($v < $s['min'] || $v > $s['max']) {
                    $errs[] = ['code' => 'param_out_of_range', 'module' => $idx, 'param' => $k,
                        'message' => "Módulo {$idx}: {$s['label']} = {$v} fora do permitido ({$s['min']} a {$s['max']}".(isset($s['unit']) ? " {$s['unit']}" : '').').'];

                    continue;
                }
            } elseif ($s['type'] === 'enum') {
                if (! in_array($v, $s['options'], true)) {
                    $errs[] = ['code' => 'param_invalid', 'module' => $idx, 'param' => $k, 'message' => "Módulo {$idx}: {$s['label']} inválido."];

                    continue;
                }
            }
            $out[$k] = $v;
            $origin[$k] = 'given';
        }

        return [$out, $origin, $errs];
    }

    private function finish(array $res, array $rules): array
    {
        $mods = $res['modules'] ?? [];
        $overall = ['width' => 0, 'height' => 0, 'depth' => 0];
        foreach ($res['components'] as $c) {
            foreach ($c['placements'] as $p) {
                $overall['width'] = max($overall['width'], $p['x'] + $p['sx']);
                $overall['height'] = max($overall['height'], $p['y'] + $p['sy']);
                $overall['depth'] = max($overall['depth'], $p['z'] + $p['sz']);
            }
        }
        $out = [
            'engine_version' => self::VERSION,
            'ok' => $res['errors'] === [],
            'preliminary' => true,
            'rules' => $rules,
            'modules' => $mods,
            'overall' => $overall,
            'components' => $res['components'],
            'hardware' => $res['hardware'],
            'joints' => $res['joints'],
            'module_hardware' => $res['module_hardware'] ?? [],
            'totals' => $res['totals'],
            'warnings' => $res['warnings'],
            'errors' => $res['errors'],
        ];
        $out['hash'] = hash('sha256', json_encode([$out['rules'], $out['modules'], $out['components'], $out['hardware'], $out['joints']], JSON_UNESCAPED_UNICODE));

        return $out;
    }
}
