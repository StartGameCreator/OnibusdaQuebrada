<?php

namespace Tests\Unit;

use App\Domains\Geolocation\Support\Geo;
use PHPUnit\Framework\TestCase;

class GeoTest extends TestCase
{
    public function test_distance_of_one_degree_of_latitude_is_about_111_km(): void
    {
        $d = Geo::distanceMeters(-15.0, -47.9, -16.0, -47.9);
        $this->assertEqualsWithDelta(111_195, $d, 200);
    }

    public function test_bearing_north_and_east(): void
    {
        $this->assertEqualsWithDelta(0, Geo::bearing(-15.8, -47.9, -15.7, -47.9), 0.01);
        $this->assertEqualsWithDelta(90, Geo::bearing(-15.8, -47.9, -15.8, -47.8), 0.1);
    }

    public function test_destination_round_trip(): void
    {
        [$lat, $lng] = Geo::destination(-15.79, -47.88, 45, 1000);
        $this->assertEqualsWithDelta(1000, Geo::distanceMeters(-15.79, -47.88, $lat, $lng), 0.5);
    }

    public function test_null_island_is_invalid(): void
    {
        $this->assertFalse(Geo::isValidCoordinate(0.0, 0.0));
        $this->assertTrue(Geo::isValidCoordinate(-15.79, -47.88));
    }

    public function test_distance_to_polyline(): void
    {
        $route = [[-47.90, -15.79], [-47.88, -15.79]];
        $this->assertEqualsWithDelta(55, Geo::distanceToPolylineMeters(-15.7905, -47.885, $route), 3);
        $this->assertGreaterThan(4000, Geo::distanceToPolylineMeters(-15.75, -47.88, $route));
        $this->assertInfinite(Geo::distanceToPolylineMeters(-15.79, -47.88, []));
    }
}
