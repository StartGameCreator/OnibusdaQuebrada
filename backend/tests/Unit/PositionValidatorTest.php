<?php

namespace Tests\Unit;

use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Services\PositionValidator;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class PositionValidatorTest extends TestCase
{
    private PositionValidator $validator;

    private CarbonImmutable $now;

    protected function setUp(): void
    {
        $this->validator = new PositionValidator([
            'max_accuracy_m' => 100,
            'max_speed_kmh' => 120,
            'max_future_skew_s' => 30,
            'max_sample_age_s' => 21600,
            'operation_bbox' => ['south' => -16.70, 'west' => -48.60, 'north' => -15.00, 'east' => -46.90],
        ]);
        $this->now = CarbonImmutable::parse('2026-12-01T12:00:00Z');
    }

    private function sample(float $lat = -15.79, float $lng = -47.88, int $secondsAgo = 0, ?float $acc = 10): PositionSample
    {
        return new PositionSample($lat, $lng, $this->now->subSeconds($secondsAgo), $acc, 30.0, 90.0);
    }

    public function test_accepts_good_sample(): void
    {
        $r = $this->validator->validate($this->sample(), null, $this->now);
        $this->assertTrue($r['accepted']);
    }

    public function test_rejects_low_accuracy(): void
    {
        $r = $this->validator->validate($this->sample(acc: 500), null, $this->now);
        $this->assertSame(PositionValidator::REJECT_LOW_ACCURACY, $r['reason']);
    }

    public function test_rejects_outside_operation_area(): void
    {
        $r = $this->validator->validate($this->sample(lat: -23.55, lng: -46.63), null, $this->now); // São Paulo
        $this->assertSame(PositionValidator::REJECT_OUTSIDE_AREA, $r['reason']);
    }

    public function test_rejects_future_timestamp(): void
    {
        $r = $this->validator->validate($this->sample(secondsAgo: -120), null, $this->now);
        $this->assertSame(PositionValidator::REJECT_FUTURE_TIMESTAMP, $r['reason']);
    }

    public function test_rejects_impossible_jump(): void
    {
        $prev = ['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => $this->now->subSeconds(10)];
        // ~11 km em 10 s
        $r = $this->validator->validate($this->sample(lat: -15.69), $prev, $this->now);
        $this->assertSame(PositionValidator::REJECT_IMPOSSIBLE_JUMP, $r['reason']);
    }

    public function test_accepts_normal_movement(): void
    {
        $prev = ['lat' => -15.7900, 'lng' => -47.88, 'recorded_at' => $this->now->subSeconds(10)];
        // ~110 m em 10 s ≈ 40 km/h
        $r = $this->validator->validate($this->sample(lat: -15.7890), $prev, $this->now);
        $this->assertTrue($r['accepted']);
    }

    public function test_rejects_duplicate(): void
    {
        $prev = ['lat' => -15.79, 'lng' => -47.88, 'recorded_at' => $this->now];
        $r = $this->validator->validate($this->sample(), $prev, $this->now);
        $this->assertSame(PositionValidator::REJECT_DUPLICATE, $r['reason']);
    }

    public function test_flags_zero_accuracy_as_suspicious(): void
    {
        $r = $this->validator->validate($this->sample(acc: 0.0), null, $this->now);
        $this->assertTrue($r['accepted']);
        $this->assertContains(PositionValidator::FLAG_SUSPICIOUS_ACCURACY, $r['flags']);
    }
}
