<?php

namespace Tests\Unit;

use App\Domains\Geolocation\Support\Geo;
use App\Domains\Tracking\Support\RouteTrace;
use PHPUnit\Framework\TestCase;

class RouteTraceTest extends TestCase
{
    private const A = [-47.90, -15.80];

    private const B = [-47.87, -15.80];

    private const C = [-47.87, -15.77];

    /** Ônibus a ~36 km/h, um ponto a cada 10 s, com erro de GPS de até ~10 m. */
    private function drive(array $corners, int $seed = 1): array
    {
        mt_srand($seed);
        $out = [];
        $at = 1000;
        for ($i = 1; $i < count($corners); $i++) {
            [$a, $b] = [$corners[$i - 1], $corners[$i]];
            $steps = max(1, (int) round(Geo::distanceMeters($a[1], $a[0], $b[1], $b[0]) / 100));
            for ($s = 0; $s < $steps; $s++, $at += 10) {
                $out[] = ['lng' => $a[0] + ($b[0] - $a[0]) * $s / $steps + mt_rand(-9, 9) / 1e5, 'lat' => $a[1] + ($b[1] - $a[1]) * $s / $steps + mt_rand(-9, 9) / 1e5, 'accuracy' => 10.0, 'at' => $at];
            }
        }
        $last = end($corners);
        $out[] = ['lng' => $last[0], 'lat' => $last[1], 'accuracy' => 10.0, 'at' => $at];

        return $out;
    }

    private function near(array $expected, array $actual, float $m = 60): void
    {
        $this->assertLessThan($m, Geo::distanceMeters($expected[1], $expected[0], $actual[1], $actual[0]));
    }

    public function test_agreeing_trips_become_a_simple_route_through_the_corner(): void
    {
        $trips = array_map(fn ($s) => RouteTrace::trip($this->drive([self::A, self::B, self::C], $s), 2000), [1, 2, 3]);
        $r = RouteTrace::consensus($trips, 3, 2000);

        $this->assertSame(3, $r['trips']);
        $this->near(self::A, $r['coordinates'][0]);
        $this->near(self::C, end($r['coordinates']));
        $this->assertLessThan(60, Geo::distanceToPolylineMeters(self::B[1], self::B[0], $r['coordinates']));
        $this->assertLessThan(count($trips[0]), count($r['coordinates']));
        $this->assertNull(RouteTrace::consensus(array_slice($trips, 0, 2), 3, 2000)); // duas viagens não bastam
    }

    public function test_garage_leg_and_one_day_detour_are_left_out(): void
    {
        $garage = [-47.93, -15.83];
        $detour = [-47.885, -15.788];
        $trips = [
            RouteTrace::trip($this->drive([$garage, self::A, self::B, self::C], 1), 2000),
            RouteTrace::trip($this->drive([self::A, [-47.89, -15.80], $detour, [-47.88, -15.80], self::B, self::C], 2), 2000),
            RouteTrace::trip($this->drive([self::A, self::B, self::C], 3), 2000),
            RouteTrace::trip($this->drive([self::A, self::B, self::C], 4), 2000),
        ];
        $r = RouteTrace::consensus($trips, 3, 2000);

        $this->near(self::A, $r['coordinates'][0], 130);
        $this->assertGreaterThan(500, Geo::distanceToPolylineMeters($detour[1], $detour[0], $r['coordinates']));
    }

    public function test_return_in_the_same_operation_is_cut_but_a_loop_line_is_kept(): void
    {
        $cycles = RouteTrace::trip($this->drive([self::A, self::B, self::C, self::B, self::A, self::B, self::C]), 2000);
        $this->near(self::C, end($cycles), 120);
        $this->assertEqualsWithDelta(RouteTrace::length(RouteTrace::trip($this->drive([self::A, self::B, self::C]), 2000)), RouteTrace::length($cycles), 300);

        $loop = RouteTrace::trip($this->drive([self::A, self::B, self::C, [-47.90, -15.77], self::A]), 2000);
        $this->near(self::A, end($loop), 200);
        $this->assertGreaterThan(12000, RouteTrace::length($loop));
    }

    public function test_opposite_direction_does_not_confirm_the_route(): void
    {
        $go = RouteTrace::trip($this->drive([self::A, self::B, self::C], 1), 2000);
        $back = RouteTrace::trip($this->drive([self::C, self::B, self::A], 2), 2000);
        $this->assertFalse(RouteTrace::follows($go, $back));
        $this->assertNull(RouteTrace::consensus([$go, $back, $back], 3, 2000));
    }

    public function test_signal_gap_splits_the_trip_and_long_stop_does_not(): void
    {
        $points = $this->drive([self::A, self::B, self::C]);
        $full = RouteTrace::length(RouteTrace::trip($points, 2000));

        $gap = array_values(array_filter($points, fn ($p, $i) => $i < 20 || $i > 35, ARRAY_FILTER_USE_BOTH)); // 1,6 km sem sinal
        $this->assertLessThan($full * 0.7, RouteTrace::length(RouteTrace::trip($gap, 1000)));

        $stop = [];
        foreach ($points as $i => $p) {
            $p['at'] += $i > 20 ? 600 : 0;
            $stop[] = $p;
            if ($i === 20) {
                for ($s = 10; $s <= 600; $s += 10) {
                    $stop[] = ['at' => $p['at'] + $s] + $p;
                }
            }
        }
        $this->assertEqualsWithDelta($full, RouteTrace::length(RouteTrace::trip($stop, 2000)), 100);
    }
}
