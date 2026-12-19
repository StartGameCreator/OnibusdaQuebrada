<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Tracking\Models\TrackerDevice;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Cadastro de rastreadores físicos por veículo (gestores da empresa ou administração). */
class TrackerDeviceController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/vehicles/{vehicle}/trackers */
    public function index(Vehicle $vehicle): JsonResponse
    {
        $this->authorize('update', $vehicle);

        return response()->json(['data' => TrackerDevice::where('vehicle_id', $vehicle->id)->latest()->get()]);
    }

    /** POST /api/v1/admin/vehicles/{vehicle}/trackers — devolve o token uma única vez */
    public function store(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('update', $vehicle);
        $data = $request->validate([
            'label' => ['required', 'string', 'max:80'],
            'identifier' => ['nullable', 'string', 'max:64'],
        ]);
        $device = TrackerDevice::create([...$data, 'vehicle_id' => $vehicle->id, 'token_hash' => str_repeat('0', 64), 'created_by' => $request->user()->id]);
        $token = $device->issueToken();
        $this->audit->log('fleet.tracker.created', $device, ['vehicle_id' => $vehicle->id]);

        return response()->json(['data' => $device, 'token' => $token, 'endpoint' => route('api.v1.trackers.positions')], 201);
    }

    /** POST /api/v1/admin/trackers/{tracker}/rotate — invalida o token anterior */
    public function rotate(TrackerDevice $tracker): JsonResponse
    {
        $this->authorize('update', $tracker->vehicle);
        $token = $tracker->issueToken();
        $this->audit->log('fleet.tracker.rotated', $tracker);

        return response()->json(['data' => $tracker, 'token' => $token]);
    }

    /** DELETE /api/v1/admin/trackers/{tracker} — desativa (mantém histórico) */
    public function destroy(TrackerDevice $tracker): Response
    {
        $this->authorize('update', $tracker->vehicle);
        $tracker->update(['is_active' => false]);
        $this->audit->log('fleet.tracker.deactivated', $tracker);

        return response()->noContent();
    }
}
