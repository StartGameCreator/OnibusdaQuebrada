<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Casos dos motores do Mecânicos (agenda, recursos, avaliações) em tests/Mecanica/*_cases.php. */
class MecanicosCasesTest extends TestCase
{
    public static function cases(): array
    {
        $out = [];
        foreach (glob(__DIR__.'/../Mecanica/*_cases.php') as $file) {
            foreach (require $file as $name => $fn) {
                $out[$name] = [$fn];
            }
        }

        return $out;
    }

    #[DataProvider('cases')]
    public function test_case(\Closure $fn): void
    {
        $this->assertSame([], $fn());
    }
}
