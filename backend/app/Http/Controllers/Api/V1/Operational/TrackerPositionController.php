<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Models\TrackerDevice;
use App\Domains\Tracking\Services\PositionIngestionService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrackerPositionController extends Controller
{
    public function __construct(private readonly PositionIngestionService $ingestion) {}

    /**
     * POST /api/v1/trackers/positions — Authorization: Bearer odqt_{id}.{segredo}
     * Corpo: {"samples":[{lat,lng,recorded_at,accuracy?,speed?,heading?}]}
     */
    public function store(Request $request): JsonResponse
    {
        $device = TrackerDevice::fromToken($request->bearerToken());
        if (! $device) {
            return response()->json(['error' => 'invalid_tracker_token', 'message' => 'Rastreador não autorizado.'], 401);
        }

        $max = (int) config('onibus.tracking.max_batch_size');
        $data = $request->validate([
            'samples' => ['required', 'array', 'min:1', 'max:'.$max],
            'samples.*.lat' => ['required', 'numeric', 'between:-90,90'],
            'samples.*.lng' => ['required', 'numeric', 'between:-180,180'],
            'samples.*.recorded_at' => ['required', 'date'],
            'samples.*.accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'samples.*.speed' => ['nullable', 'numeric'],
            'samples.*.heading' => ['nullable', 'numeric', 'between:0,360'],
        ]);

        $device->forceFill(['last_seen_at' => now()])->save();

        $session = OperationalSession::where('vehicle_id', $device->vehicle_id)
            ->where('status', OperationalSession::STATUS_ACTIVE)
            ->latest('started_at')
            ->first();

        if (! $session) {
            // Sem operação ativa: a posição não é publicada (não se sabe linha nem sentido).
            $device->increment('rejected_batches');

            return response()->json(['error' => 'no_active_session', 'message' => 'O veículo não está em operação. Nada foi publicado.', 'retry_after_s' => 60], 409);
        }

        $samples = array_map(fn (array $s) => PositionSample::fromArray($s), $data['samples']);
        $result = $this->ingestion->ingest($session, $samples);
        $device->increment('accepted_samples', $result['accepted']);

        return response()->json([...$result, 'session' => ['line_variant_id' => $session->line_variant_id]]);
    }
}
