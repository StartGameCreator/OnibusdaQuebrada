<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Fleet\Models\Vehicle;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class VehicleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/vehicles?company_id=&status= */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $allowed = $user->hasPermission('companies.manage') ? null : $user->approvedCompanyIds([...MemberPosition::managers(), MemberPosition::Inspector->value]);
        abort_if($allowed === [], 403);

        $vehicles = Vehicle::query()
            ->when($allowed !== null, fn ($q) => $q->whereIn('company_id', $allowed))
            ->when($request->filled('company_id'), fn ($q) => $q->where('company_id', $request->integer('company_id')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->input('status')))
            ->with(['company:id,trade_name', 'defaultLine:id,code'])
            ->orderBy('prefix')
            ->paginate(50);

        return response()->json($vehicles);
    }

    /** POST /api/v1/admin/vehicles */
    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage', [Vehicle::class, $request->integer('company_id')]);
        $vehicle = Vehicle::create([...$this->validated($request), 'status' => $request->input('status', Vehicle::STATUS_ACTIVE)]);
        $this->audit->log('fleet.vehicle.created', $vehicle);

        return response()->json(['data' => $vehicle], 201);
    }

    /** PUT /api/v1/admin/vehicles/{vehicle} — inclui aprovação de veículos solicitados (status=active) */
    public function update(Request $request, Vehicle $vehicle): JsonResponse
    {
        $this->authorize('update', $vehicle);
        $request->merge(['company_id' => $vehicle->company_id]);
        $vehicle->update($this->validated($request, $vehicle));
        $this->audit->log('fleet.vehicle.updated', $vehicle, ['status' => $vehicle->status]);

        return response()->json(['data' => $vehicle]);
    }

    private function validated(Request $request, ?Vehicle $vehicle = null): array
    {
        $request->merge(['plate' => Vehicle::normalizePlate((string) $request->input('plate'))]);
        $companyId = $request->integer('company_id');

        return $request->validate([
            'company_id' => ['required', 'integer', 'exists:companies,id'],
            'prefix' => ['required', 'string', 'max:30', Rule::unique('vehicles')->where('company_id', $companyId)->ignore($vehicle?->id)],
            'fleet_number' => ['required', 'string', 'max:30', Rule::unique('vehicles')->where('company_id', $companyId)->ignore($vehicle?->id)],
            'plate' => ['required', 'regex:/^[A-Z]{3}[0-9][A-Z0-9][0-9]{2}$/', Rule::unique('vehicles', 'plate')->ignore($vehicle?->id)],
            'model' => ['nullable', 'string', 'max:80'],
            'manufacturer' => ['nullable', 'string', 'max:80'],
            'year' => ['nullable', 'integer', 'between:1980,'.(now()->year + 1)],
            'capacity' => ['nullable', 'integer', 'between:1,400'],
            'is_accessible' => ['boolean'],
            'default_line_id' => ['nullable', 'integer', Rule::exists('transit_lines', 'id')->where('company_id', $companyId)],
            'status' => ['sometimes', Rule::in([Vehicle::STATUS_PENDING, Vehicle::STATUS_ACTIVE, Vehicle::STATUS_MAINTENANCE, Vehicle::STATUS_INACTIVE])],
            'is_demo' => ['sometimes', 'boolean'],
        ]);
    }
}
