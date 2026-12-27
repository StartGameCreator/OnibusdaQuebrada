<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\LineVariant;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Pontos de ônibus e sequência de paradas por sentido. Fonte obrigatória (dado oficial). */
class BusStopController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** POST /api/v1/admin/stops */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('stops.manage'), 403);

        $data = $request->validate([
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'],
            'code' => ['nullable', 'string', 'max:40'],
            'name' => ['required', 'string', 'max:255'],
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
            'has_shelter' => ['nullable', 'boolean'],
            'is_accessible' => ['nullable', 'boolean'],
            'source' => ['required', 'string', 'max:60'],
            'source_reference' => ['nullable', 'string', 'max:255'],
        ]);

        $stop = BusStop::create($data);
        $this->audit->log('transit.stop.created', $stop);

        return response()->json(['data' => $stop], 201);
    }

    /** PUT /api/v1/admin/variants/{variant}/stops {stop_ids: [ordem de passagem]} */
    public function sync(Request $request, LineVariant $variant): JsonResponse
    {
        abort_unless($request->user()->hasPermission('stops.manage'), 403);

        $data = $request->validate([
            'stop_ids' => ['present', 'array', 'max:300'],
            'stop_ids.*' => ['integer', 'distinct', 'exists:bus_stops,id'],
        ]);

        DB::transaction(function () use ($variant, $data) {
            $variant->stops()->detach();
            foreach ($data['stop_ids'] as $i => $id) {
                $variant->stops()->attach($id, ['sequence' => $i + 1]);
            }
        });
        $this->audit->log('transit.variant.stops_synced', $variant, ['count' => count($data['stop_ids'])]);

        return response()->json(['data' => $variant->stops()->get(['bus_stops.id', 'name', 'lat', 'lng'])]);
    }
}
