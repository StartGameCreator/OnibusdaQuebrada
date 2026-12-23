<?php

namespace App\Domains\Tracking\Services;

use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Events\VehiclePositionUpdated;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Models\VehiclePosition;
use App\Domains\Tracking\Models\VehiclePositionHistory;
use App\Domains\Trip\Services\TerminalVisitTracker;
use Carbon\CarbonImmutable;

final class PositionIngestionService
{
    public function __construct(
        private readonly PositionValidator $validator,
        private readonly LivePositionStore $live,
        private readonly TerminalVisitTracker $terminals,
    ) {}

    /**
     * Processa um lote de amostras (em tempo real ou reenviadas após perda de conexão).
     *
     * @param  list<PositionSample>  $samples
     * @return array{accepted: int, rejected: array<string, int>, live_updated: bool, next_interval_s: int}
     */
    public function ingest(OperationalSession $session, array $samples): array
    {
        if (! $session->isActive()) {
            throw new TrackingException('session_not_active', 'A operação foi encerrada. Inicie uma nova.', 409);
        }

        $session->loadMissing(['vehicle.company', 'variant.line']);
        $now = CarbonImmutable::now('UTC');

        usort($samples, fn (PositionSample $a, PositionSample $b) => $a->recordedAt <=> $b->recordedAt);

        $current = $this->live->get($session->vehicle_id);
        $previous = $current && $current->sessionId === $session->public_id
            ? ['lat' => $current->lat, 'lng' => $current->lng, 'recorded_at' => $current->recordedAt]
            : null;

        $sampleEvery = (int) config('onibus.tracking.history_sample_seconds');
        if (! $session->variant->route_geojson) {
            $sampleEvery = min($sampleEvery, (int) config('onibus.route_from_tracking.sample_seconds'));
        }
        $lastHistoryAt = $session->last_history_at ? CarbonImmutable::parse($session->last_history_at) : null;

        $accepted = 0;
        $rejected = [];
        $newest = null;
        $historyRows = [];
        $acceptedSamples = [];

        foreach ($samples as $sample) {
            $result = $this->validator->validate($sample, $previous, $now);
            if (! $result['accepted']) {
                $rejected[$result['reason']] = ($rejected[$result['reason']] ?? 0) + 1;

                continue;
            }

            $accepted++;
            $acceptedSamples[] = $sample;
            $previous = ['lat' => $sample->lat, 'lng' => $sample->lng, 'recorded_at' => $sample->recordedAt];

            if ($lastHistoryAt === null || $sample->recordedAt->diffInSeconds($lastHistoryAt, true) >= $sampleEvery) {
                $historyRows[] = [
                    'operational_session_id' => $session->id,
                    'vehicle_id' => $session->vehicle_id,
                    'line_variant_id' => $session->line_variant_id,
                    'lat' => $sample->lat,
                    'lng' => $sample->lng,
                    'speed_kmh' => $sample->speedKmh,
                    'heading' => $sample->heading,
                    'accuracy_m' => $sample->accuracyM,
                    'is_offline_replay' => $sample->offline,
                    'recorded_at' => $sample->recordedAt,
                    'received_at' => $now,
                ];
                $lastHistoryAt = $sample->recordedAt;
            }

            $newest = $sample;
        }

        if ($historyRows) {
            VehiclePositionHistory::insert($historyRows);
        }

        // Check-in/check-out em terminais e registro de viagens (tempo de percurso)
        $this->terminals->process($session, $acceptedSamples);

        $liveUpdated = false;
        if ($newest && (! $current || $current->sessionId !== $session->public_id || $newest->recordedAt->gt($current->recordedAt))) {
            $position = $this->toLive($session, $newest);
            $this->live->put($position);
            $liveUpdated = true;

            VehiclePosition::updateOrCreate(['vehicle_id' => $session->vehicle_id], [
                'operational_session_id' => $session->id,
                'lat' => $newest->lat,
                'lng' => $newest->lng,
                'speed_kmh' => $newest->speedKmh,
                'heading' => $newest->heading,
                'accuracy_m' => $newest->accuracyM,
                'recorded_at' => $newest->recordedAt,
            ]);

            VehiclePositionUpdated::dispatch($position);
        }

        $session->forceFill([
            'last_position_at' => $newest ? $now : $session->last_position_at,
            'last_history_at' => $lastHistoryAt,
            'accepted_samples' => $session->accepted_samples + $accepted,
            'rejected_samples' => $session->rejected_samples + array_sum($rejected),
        ])->save();

        return [
            'accepted' => $accepted,
            'rejected' => $rejected,
            'live_updated' => $liveUpdated,
            'next_interval_s' => (int) config('onibus.tracking.min_interval'),
        ];
    }

    private function toLive(OperationalSession $session, PositionSample $s): LivePosition
    {
        $vehicle = $session->vehicle;
        $variant = $session->variant;
        $line = $variant->line;

        return new LivePosition(
            vehicleId: $vehicle->id,
            vehiclePrefix: $vehicle->prefix,
            vehicleAccessible: (bool) $vehicle->is_accessible,
            companyName: $vehicle->company->trade_name,
            lineId: $line->id,
            lineCode: $line->code,
            lineName: $line->name,
            variantId: $variant->id,
            direction: $variant->direction,
            origin: $variant->origin,
            destination: $variant->destination,
            lat: $s->lat,
            lng: $s->lng,
            speedKmh: $s->speedKmh,
            heading: $s->heading,
            accuracyM: $s->accuracyM,
            recordedAt: $s->recordedAt,
            offlineReplay: $s->offline,
            isDemo: (bool) $session->is_demo,
            sessionId: $session->public_id,
        );
    }
}
