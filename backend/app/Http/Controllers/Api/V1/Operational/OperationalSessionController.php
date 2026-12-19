<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Tracking\Data\PositionSample;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Services\OperationalSessionService;
use App\Domains\Tracking\Services\PositionIngestionService;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartOperationalSessionRequest;
use App\Http\Requests\StorePositionsRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OperationalSessionController extends Controller
{
    public function __construct(
        private readonly OperationalSessionService $sessions,
        private readonly PositionIngestionService $ingestion,
    ) {}

    /** POST /api/v1/operational/sessions — Iniciar Operação */
    public function store(StartOperationalSessionRequest $request): JsonResponse
    {
        $session = $this->sessions->start(
            user: $request->user(),
            vehicleId: $request->integer('vehicle_id'),
            variantId: $request->integer('line_variant_id'),
            shift: (string) $request->input('shift'),
            source: (string) $request->input('source', 'pwa'),
            deviceLabel: $request->input('device_label'),
            replaceOwnSession: $request->boolean('replace_active'),
        );

        return response()->json(['data' => $this->present($session)], 201);
    }

    /** GET /api/v1/operational/sessions/current */
    public function current(Request $request): JsonResponse
    {
        $session = OperationalSession::active()->where('user_id', $request->user()->id)->first();

        return response()->json(['data' => $session ? $this->present($session) : null]);
    }

    /** POST /api/v1/operational/sessions/{session}/positions */
    public function positions(StorePositionsRequest $request, OperationalSession $session): JsonResponse
    {
        $samples = array_map(fn (array $s) => PositionSample::fromArray($s), $request->validated('samples'));

        return response()->json($this->ingestion->ingest($session, $samples));
    }

    /** POST /api/v1/operational/sessions/{session}/end — Encerrar Operação */
    public function end(Request $request, OperationalSession $session): JsonResponse
    {
        abort_unless($session->user_id === $request->user()->id, 403);
        $this->sessions->end($session, 'user');

        return response()->json(['data' => $this->present($session->refresh())]);
    }

    private function present(OperationalSession $s): array
    {
        $s->loadMissing(['vehicle:id,prefix,company_id', 'variant.line:id,code,name']);

        return [
            'id' => $s->public_id,
            'status' => $s->status,
            'shift' => $s->shift,
            'started_at' => $s->started_at?->toIso8601String(),
            'ended_at' => $s->ended_at?->toIso8601String(),
            'last_position_at' => $s->last_position_at?->toIso8601String(),
            'accepted_samples' => $s->accepted_samples,
            'rejected_samples' => $s->rejected_samples,
            'vehicle' => ['id' => $s->vehicle->id, 'prefix' => $s->vehicle->prefix],
            'line' => [
                'id' => $s->variant->line->id,
                'code' => $s->variant->line->code,
                'name' => $s->variant->line->name,
                'variant_id' => $s->variant->id,
                'direction' => $s->variant->direction,
                'destination' => $s->variant->destination,
            ],
            'is_demo' => $s->is_demo,
            'upload_interval_s' => config('onibus.tracking.min_interval'),
        ];
    }
}
