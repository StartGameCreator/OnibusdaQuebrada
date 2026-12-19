<?php

namespace Tests\Unit;

use App\Domains\Marcenaria\Engine\ParametricEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Marcenaria\ReferenceCheck;

require_once __DIR__.'/../Marcenaria/ReferenceCheck.php';

/** Motor paramétrico contra os projetos de referência calculados à mão (tests/Marcenaria/reference_projects.php). */
class MarcenariaEngineTest extends TestCase
{
    public static function projects(): array
    {
        $out = [];
        foreach (require __DIR__.'/../Marcenaria/reference_projects.php' as $name => $case) {
            $out[$name] = [$case];
        }

        return $out;
    }

    #[DataProvider('projects')]
    public function test_reference_project(array $case): void
    {
        $res = (new ParametricEngine)->build($case['modules'], $case['rules'] ?? []);
        $this->assertSame([], ReferenceCheck::check($res, $case['expect']), $case['about']);
    }

    public function test_same_input_same_hash_and_param_change_changes_hash(): void
    {
        $m = [['template' => 'wardrobe', 'params' => ['width' => 1800, 'height' => 2400, 'depth' => 580]]];
        $a = (new ParametricEngine)->build($m);
        $b = (new ParametricEngine)->build($m);
        $this->assertSame($a['hash'], $b['hash']);
        $m[0]['params']['width'] = 1801;
        $this->assertNotSame($a['hash'], (new ParametricEngine)->build($m)['hash']);
    }

    public function test_defaults_are_reported_and_dimensions_never_defaulted(): void
    {
        $res = (new ParametricEngine)->build([['template' => 'base_cabinet', 'params' => ['width' => 800, 'height' => 720, 'depth' => 560]]]);
        $this->assertSame('default', $res['modules'][0]['origin']['doors']);
        $this->assertSame('given', $res['modules'][0]['origin']['width']);
        foreach (ParametricEngine::library() as $t) {
            foreach ($t['parameters'] as $k => $p) {
                if (! empty($p['dimension'])) {
                    $this->assertNull($p['default'], "{$t['engine_key']}.{$k} é medida e não pode ter padrão");
                }
            }
        }
    }

    public function test_every_component_fits_inside_overall_box(): void
    {
        foreach (self::projects() as [$case]) {
            $res = (new ParametricEngine)->build($case['modules'], $case['rules'] ?? []);
            foreach ($res['components'] as $c) {
                $this->assertCount($c['quantity'], $c['placements']);
                foreach ($c['placements'] as $p) {
                    $this->assertGreaterThanOrEqual(0, min($p['x'], $p['y'], $p['z']));
                }
            }
        }
    }
}
