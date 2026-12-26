<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Casos dos motores da TV (grade, audiência, fontes) em tests/Tv/*_cases.php. */
class TvCasesTest extends TestCase
{
    public static function cases(): array
    {
        $out = [];
        foreach (glob(__DIR__.'/../Tv/*_cases.php') as $file) {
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
