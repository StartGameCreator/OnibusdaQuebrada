<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Enums\MemberPosition;
use App\Domains\Company\Models\Company;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CompanyController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/companies — administradores veem todas; gestores só as suas */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Company::class);
        $user = $request->user();

        $companies = Company::query()
            ->unless($user->hasPermission('companies.manage'), fn ($q) => $q->whereIn('id', $user->approvedCompanyIds(MemberPosition::managers())))
            ->withCount(['vehicles', 'lines', 'members' => fn ($q) => $q->where('status', 'pending')])
            ->with('municipalities:id,name')
            ->orderBy('trade_name')
            ->paginate(25);

        return response()->json($companies);
    }

    /** POST /api/v1/admin/companies */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Company::class);
        $company = Company::create($this->validated($request));
        $company->municipalities()->sync($request->input('municipality_ids', []));
        $this->audit->log('company.created', $company);

        return response()->json(['data' => $company->load('municipalities:id,name')], 201);
    }

    /** GET /api/v1/admin/companies/{company} */
    public function show(Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return response()->json(['data' => $company->load('municipalities:id,name')->loadCount(['vehicles', 'lines', 'members'])]);
    }

    /** PUT /api/v1/admin/companies/{company} */
    public function update(Request $request, Company $company): JsonResponse
    {
        $this->authorize('update', $company);
        $data = $this->validated($request, $company);

        // Somente administração altera status operacional e marca de demonstração
        if (! $request->user()->hasPermission('companies.manage')) {
            unset($data['operational_status'], $data['is_demo']);
        }

        $company->update($data);
        if ($request->has('municipality_ids')) {
            $company->municipalities()->sync($request->input('municipality_ids', []));
        }
        $this->audit->log('company.updated', $company, ['fields' => array_keys($data)]);

        return response()->json(['data' => $company->load('municipalities:id,name')]);
    }

    /** POST /api/v1/admin/companies/{company}/invite-code — gera novo código (invalida o anterior) */
    public function regenerateInvite(Company $company): JsonResponse
    {
        $this->authorize('manageMembers', $company);
        $company->update(['invite_code' => Company::newInviteCode()]);
        $this->audit->log('company.invite_code.regenerated', $company);

        return response()->json(['invite_code' => $company->invite_code]);
    }

    private function validated(Request $request, ?Company $company = null): array
    {
        $request->merge(['cnpj' => $request->filled('cnpj') ? preg_replace('/\D/', '', (string) $request->input('cnpj')) : null]);

        return $request->validate([
            'legal_name' => ['required', 'string', 'max:255'],
            'trade_name' => ['required', 'string', 'max:255'],
            'cnpj' => ['nullable', 'digits:14', Rule::unique('companies', 'cnpj')->ignore($company?->id)],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'operational_status' => ['sometimes', Rule::in(['active', 'suspended', 'inactive'])],
            'is_demo' => ['sometimes', 'boolean'],
            'municipality_ids' => ['sometimes', 'array'],
            'municipality_ids.*' => ['integer', 'exists:municipalities,id'],
        ]);
    }
}
