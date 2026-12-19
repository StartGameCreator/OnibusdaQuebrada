<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Trip\Services\OnboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OnboardController extends Controller
{
    public function __construct(private readonly OnboardService $onboard) {}

    /** POST /api/v1/vehicles/{vehicle}/onboard {device_id, lat, lng, accuracy?} — "Estou neste ônibus" */
    public function store(Request $request, Vehicle $vehicle): JsonResponse
    {
        $data = $request->validate([
            'device_id' => ['required', 'string', 'min:16', 'max:64'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        $checkin = $this->onboard->checkIn(
            $vehicle->id, $data['device_id'], (float) $data['lat'], (float) $data['lng'],
            isset($data['accuracy']) ? (float) $data['accuracy'] : null,
        );

        $count = $this->onboard->counts([$checkin->operational_session_id])[$checkin->operational_session_id] ?? 0;

        return response()->json([
            'vehicle_id' => $vehicle->id,
            'expires_at' => $checkin->expires_at->toIso8601ZuluString(),
            'onboard' => OnboardService::present($count, $vehicle->capacity),
            'message' => 'Boa viagem! Você conta como usuário do app a bordo até descer ou a viagem terminar.',
        ], 201);
    }

    /** DELETE /api/v1/vehicles/onboard {device_id} — "Desci" */
    public function destroy(Request $request): Response
    {
        $data = $request->validate(['device_id' => ['required', 'string', 'min:16', 'max:64']]);
        $this->onboard->checkOut($data['device_id']);

        return response()->noContent();
    }

    /** GET /api/v1/vehicles/{vehicle}/onboard — contagem atual (agregada) */
    public function show(Vehicle $vehicle): JsonResponse
    {
        $session = OperationalSession::active()->where('vehicle_id', $vehicle->id)->first();
        $count = $session ? ($this->onboard->counts([$session->id])[$session->id] ?? 0) : 0;

        return response()->json([
            'operating' => (bool) $session,
            'onboard' => OnboardService::present($count, $vehicle->capacity),
            'capacity' => $vehicle->capacity,
        ]);
    }
}
