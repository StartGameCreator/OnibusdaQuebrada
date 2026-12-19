<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Company\Models\Company;
use App\Domains\Tracking\Contracts\LivePositionStore;
use App\Domains\Tracking\Models\OperationalSession;
use App\Domains\Tracking\Support\Freshness;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;

class FleetMonitorController extends Controller
{
    public function __construct(private readonly LivePositionStore $live) {}

    /**
     * GET /api/v1/admin/companies/{company}/fleet/live
     * Dashboard operacional: só a própria empresa vê quem está operando cada veículo.
     */
    public function __invoke(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);

        $sessions = OperationalSession::active()
            ->where('company_id', $company->id)
            ->with(['user:id,name', 'vehicle:id,prefix,plate', 'variant.line:id,code'])
            ->get();

        return response()->json(['data' => $sessions->map(function (OperationalSession $s) {
            $p = $this->live->get($s->vehicle_id);

            return [
                'session_id' => $s->public_id,
                'operator' => $s->user->name,
                'shift' => $s->shift,
                'vehicle' => ['id' => $s->vehicle->id, 'prefix' => $s->vehicle->prefix, 'plate' => $s->vehicle->plate],
                'line_code' => $s->variant->line->code,
                'direction' => $s->variant->direction,
                'started_at' => $s->started_at->toIso8601String(),
                'accepted_samples' => $s->accepted_samples,
                'rejected_samples' => $s->rejected_samples,
                'position' => $p ? [
                    'lat' => $p->lat, 'lng' => $p->lng, 'recorded_at' => $p->recordedAt->toIso8601ZuluString(),
                    'freshness' => Freshness::classify($p->recordedAt, $p->offlineReplay),
                ] : null,
            ];
        })]);
    }
}
