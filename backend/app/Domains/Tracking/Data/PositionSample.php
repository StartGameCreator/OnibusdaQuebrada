<?php

namespace App\Domains\Tracking\Data;

use Carbon\CarbonImmutable;

/** Uma leitura de GPS enviada pelo dispositivo. */
final readonly class PositionSample
{
    public function __construct(
        public float $lat,
        public float $lng,
        public CarbonImmutable $recordedAt,
        public ?float $accuracyM = null,
        public ?float $speedKmh = null,
        public ?float $heading = null,
        public bool $offline = false,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            lat: (float) $data['lat'],
            lng: (float) $data['lng'],
            recordedAt: CarbonImmutable::parse($data['recorded_at'])->utc(),
            accuracyM: isset($data['accuracy']) ? (float) $data['accuracy'] : null,
            speedKmh: isset($data['speed']) ? (float) $data['speed'] : null,
            heading: isset($data['heading']) ? (float) $data['heading'] : null,
            offline: (bool) ($data['offline'] ?? false),
        );
    }
}
