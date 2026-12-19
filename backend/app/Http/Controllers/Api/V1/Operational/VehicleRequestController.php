<?php

namespace App\Http\Controllers\Api\V1\Operational;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Fleet\Models\Vehicle;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VehicleRequestController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** POST /api/v1/operational/vehicles — motorista/cobrador solicita cadastro (fica pendente de aprovação) */
    public function store(Request $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission('vehicles.request'), 403);

        $request->merge(['plate' => Vehicle::normalizePlate((string) $request->input('plate'))]);

        $data = $request->validate([
            'company_id' => ['required', 'integer', Rule::in($request->user()->approvedCompanyIds(MemberPosition::operators()))],
            'prefix' => ['required', 'string', 'max:30', Rule::unique('vehicles')->where('company_id', $request->input('company_id'))],
            'fleet_number' => ['required', 'string', 'max:30', Rule::unique('vehicles')->where('company_id', $request->input('company_id'))],
            'plate' => ['required', 'regex:/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', 'unique:vehicles,plate'],
            'model' => ['nullable', 'string', 'max:80'],
            'manufacturer' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'capacity' => ['nullable', 'integer', 'between:1,400'],
            'is_accessible' => ['boolean'],
        ], [
            'plate.unique' => 'Esta placa já está cadastrada. Selecione o veículo existente.',
            'prefix.unique' => 'Este prefixo já existe nesta empresa.',
            'company_id.in' => 'Você precisa de vínculo aprovado com a empresa.',
        ]);

        $vehicle = Vehicle::create([
            ...$data,
            'status' => Vehicle::STATUS_PENDING,
            'requested_by' => $request->user()->id,
        ]);

        $this->audit->log('fleet.vehicle.requested', $vehicle);

        return response()->json(['data' => ['id' => $vehicle->id, 'status' => $vehicle->status]], 201);
    }
}
