<?php

namespace App\Domains\Tracking\Data;

use Carbon\CarbonImmutable;

/**
 * Posição pública de um VEÍCULO em operação. Não contém dados pessoais do profissional.
 */
final readonly class LivePosition
{
    public function __construct(
        public int $vehicleId,
        public string $vehiclePrefix,
        public bool $vehicleAccessible,
        public string $companyName,
        public int $lineId,
        public string $lineCode,
        public string $lineName,
        public int $variantId,
        public int $direction,
        public string $origin,
        public string $destination,
        public float $lat,
        public float $lng,
        public ?float $speedKmh,
        public ?float $heading,
        public ?float $accuracyM,
        public CarbonImmutable $recordedAt,
        public bool $offlineReplay,
        public bool $isDemo,
        public string $sessionId,
    ) {}

    public function toArray(): array
    {
        return [
            'vehicle_id' => $this->vehicleId,
            'vehicle_prefix' => $this->vehiclePrefix,
            'vehicle_accessible' => $this->vehicleAccessible,
            'company_name' => $this->companyName,
            'line_id' => $this->lineId,
            'line_code' => $this->lineCode,
            'line_name' => $this->lineName,
            'variant_id' => $this->variantId,
            'direction' => $this->direction,
            'origin' => $this->origin,
            'destination' => $this->destination,
            'lat' => round($this->lat, 6),
            'lng' => round($this->lng, 6),
            'speed_kmh' => $this->speedKmh !== null ? round($this->speedKmh, 1) : null,
            'heading' => $this->heading !== null ? round($this->heading) : null,
            'accuracy_m' => $this->accuracyM !== null ? round($this->accuracyM) : null,
            'recorded_at' => $this->recordedAt->toIso8601ZuluString(),
            'offline_replay' => $this->offlineReplay,
            'is_demo' => $this->isDemo,
            'session_id' => $this->sessionId,
        ];
    }

    /** Versão pública (sem identificador de sessão). */
    public function toPublicArray(): array
    {
        $data = $this->toArray();
        unset($data['session_id']);

        return $data;
    }

    public static function fromArray(array $d): self
    {
        return new self(
            vehicleId: (int) $d['vehicle_id'],
            vehiclePrefix: (string) $d['vehicle_prefix'],
            vehicleAccessible: (bool) $d['vehicle_accessible'],
            companyName: (string) $d['company_name'],
            lineId: (int) $d['line_id'],
            lineCode: (string) $d['line_code'],
            lineName: (string) $d['line_name'],
            variantId: (int) $d['variant_id'],
            direction: (int) $d['direction'],
            origin: (string) $d['origin'],
            destination: (string) $d['destination'],
            lat: (float) $d['lat'],
            lng: (float) $d['lng'],
            speedKmh: $d['speed_kmh'] ?? null,
            heading: $d['heading'] ?? null,
            accuracyM: $d['accuracy_m'] ?? null,
            recordedAt: CarbonImmutable::parse($d['recorded_at']),
            offlineReplay: (bool) $d['offline_replay'],
            isDemo: (bool) $d['is_demo'],
            sessionId: (string) $d['session_id'],
        );
    }
}
