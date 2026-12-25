<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Casos dos motores do Botecos (notas, classificação, distribuição de jurados, horários) em tests/Botecos/*_cases.php. */
class BotecosCasesTest extends TestCase
{
    public static function cases(): array
    {
        $out = [];
        foreach (glob(__DIR__.'/../Botecos/*_cases.php') as $file) {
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
