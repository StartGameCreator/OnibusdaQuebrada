<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Data\LivePosition;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\Freshness;
use App\Domains\Trip\Services\OnboardService;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LivePositionController extends Controller
{
    public function __construct(
        private readonly LivePositionStore $live,
        private readonly OnboardService $onboard,
    ) {}

    /** GET /api/v1/live/vehicles?line_id= — instantâneo inicial; atualizações chegam via WebSocket */
    public function index(Request $request): JsonResponse
    {
        $request->validate(['line_id' => ['nullable', 'integer']]);
        $lineId = $request->filled('line_id') ? $request->integer('line_id') : null;
        $hideDemo = app()->isProduction();

        $positions = collect($this->live->all($lineId))->reject(fn (LivePosition $p) => $hideDemo && $p->isDemo);
        $sessions = OperationalSession::whereIn('public_id', $positions->pluck('sessionId'))->pluck('id', 'public_id');
        $counts = $this->onboard->counts($sessions->values()->all());
        $capacity = Vehicle::whereIn('id', $positions->pluck('vehicleId'))->pluck('capacity', 'id');

        $data = $positions
            ->map(fn (LivePosition $p) => [
                ...$p->toPublicArray(),
                'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
                'capacity' => $capacity[$p->vehicleId] ?? null,
                'onboard' => OnboardService::present($counts[$sessions[$p->sessionId] ?? 0] ?? 0, $capacity[$p->vehicleId] ?? null),
            ])
            ->values();

        return response()->json(['data' => $data, 'server_time' => now()->toIso8601ZuluString()]);
    }
}
