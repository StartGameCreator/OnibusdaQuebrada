<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Company\Models\Company;
use App\Domains\Notification\Models\AppNotification;
use App\Domains\Notification\Models\CompanyAlertRule;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Avisos automáticos da empresa na chegada/saída de terminais + caixa de notificações da central. */
class CompanyAlertRuleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** GET /api/v1/admin/companies/{company}/alert-rules */
    public function index(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);

        return response()->json([
            'data' => CompanyAlertRule::where('company_id', $company->id)->with(['terminal:id,name', 'line:id,code'])->latest()->get()
                ->map(fn (CompanyAlertRule $r) => $this->present($r)),
            'placeholders' => ['{prefixo}', '{linha}', '{destino}', '{terminal}', '{hora}'],
        ]);
    }

    /** POST /api/v1/admin/companies/{company}/alert-rules */
    public function store(Request $request, Company $company): JsonResponse
    {
        $this->authorize('manageMembers', $company);
        $rule = CompanyAlertRule::create([
            ...$this->validated($request, $company),
            'company_id' => $company->id,
            'created_by' => $request->user()->id,
        ]);
        $this->audit->log('alert_rule.created', $rule);

        return response()->json(['data' => $this->present($rule->load(['terminal:id,name', 'line:id,code']))], 201);
    }

    /** PUT /api/v1/admin/companies/{company}/alert-rules/{rule} */
    public function update(Request $request, Company $company, CompanyAlertRule $rule): JsonResponse
    {
        $this->authorize('manageMembers', $company);
        abort_unless($rule->company_id === $company->id, 404);
        $rule->update($this->validated($request, $company, partial: true));
        $this->audit->log('alert_rule.updated', $rule);

        return response()->json(['data' => $this->present($rule->load(['terminal:id,name', 'line:id,code']))]);
    }

    /** DELETE /api/v1/admin/companies/{company}/alert-rules/{rule} */
    public function destroy(Company $company, CompanyAlertRule $rule): Response
    {
        $this->authorize('manageMembers', $company);
        abort_unless($rule->company_id === $company->id, 404);
        $rule->delete();
        $this->audit->log('alert_rule.deleted', $company, ['rule_id' => $rule->id]);

        return response()->noContent();
    }

    /** GET /api/v1/admin/companies/{company}/notifications — avisos para a central */
    public function notifications(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        $q = AppNotification::where('company_id', $company->id);

        return response()->json([
            'unread' => (clone $q)->whereNull('read_at')->count(),
            'data' => $q->latest()->limit(50)->get()->map(fn (AppNotification $n) => $n->toApiArray()),
        ]);
    }

    /** POST /api/v1/admin/companies/{company}/notifications/read */
    public function markRead(Company $company): JsonResponse
    {
        $this->authorize('monitorFleet', $company);
        AppNotification::where('company_id', $company->id)->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    private function validated(Request $request, Company $company, bool $partial = false): array
    {
        $req = $partial ? 'sometimes' : 'required';

        return $request->validate([
            'name' => [$req, 'string', 'max:120'],
            'event' => [$req, Rule::in(CompanyAlertRule::EVENTS)],
            'terminal_id' => ['nullable', 'integer', 'exists:terminals,id'],
            'transit_line_id' => ['nullable', 'integer', Rule::exists('transit_lines', 'id')->where('company_id', $company->id)],
            'message' => [$req, 'string', 'max:500'],
            'notify_driver' => ['sometimes', 'boolean'],
            'notify_company' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
    }

    private function present(CompanyAlertRule $r): array
    {
        return [
            'id' => $r->id,
            'name' => $r->name,
            'event' => $r->event,
            'terminal_id' => $r->terminal_id,
            'terminal' => $r->terminal?->name,
            'transit_line_id' => $r->transit_line_id,
            'line_code' => $r->line?->code,
            'message' => $r->message,
            'notify_driver' => $r->notify_driver,
            'notify_company' => $r->notify_company,
            'is_active' => $r->is_active,
            'triggered_count' => $r->triggered_count,
            'last_triggered_at' => $r->last_triggered_at?->toIso8601ZuluString(),
        ];
    }
}
