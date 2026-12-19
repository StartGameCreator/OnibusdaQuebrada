<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Casos dos motores do Marceneiros (interpretação, trava da IA, plano de corte, manual, BOM) em tests/Marcenaria/*_cases.php. */
class MarcenariaCasesTest extends TestCase
{
    public static function cases(): array
    {
        $out = [];
        foreach (glob(__DIR__.'/../Marcenaria/*_cases.php') as $file) {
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
