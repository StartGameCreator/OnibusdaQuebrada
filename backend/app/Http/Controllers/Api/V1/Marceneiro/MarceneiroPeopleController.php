<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\ContractService;
use App\Domains\Marcenaria\Erp\PortalService;
use App\Domains\Marcenaria\Erp\WorkforceService;
use App\Domains\Marcenaria\Models\EmployeeDocument;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Marcenaria\Support\PrivateFiles;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Pessoas (ADR-081, seção 28): gestão com people.view/people.manage; qualquer pessoa da equipe aponta as próprias horas e
 * despesas. Portal do cliente (seção 30): rotas do próprio cliente logado.
 */
class MarceneiroPeopleController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly WorkforceService $people, private readonly PortalService $portal) {}

    private function member(Request $r, int $w, ?string $perm): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, 'workforce');

        return $m;
    }

    private function needFinance(WorkshopMember $m): void
    {
        $this->access->requireModule($m->workshop, 'finance');
        if (! $m->can('finance.manage')) {
            throw new TrackingException('forbidden', 'Lançar no financeiro exige permissão do financeiro.', 403);
        }
    }

    public function meta(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $mine = $this->people->mine($m);

        return response()->json(['data' => ['job_roles' => McCatalog::JOB_ROLES, 'stages' => McCatalog::WORK_STAGES, 'expense_categories' => McCatalog::EXPENSE_CATEGORIES,
            'me' => $mine ? ['id' => $mine->id, 'name' => $mine->name] : null, 'can_manage' => $m->can('people.manage'), 'can_view' => $m->can('people.view'), 'can_costs' => $m->can('costs.view'),
            'can_finance' => $m->can('finance.manage'),
            'projects' => Project::where('workshop_id', $m->workshop_id)->whereNotIn('status', ['cancelled', 'archived'])->orderByDesc('id')->limit(100)->get(['id', 'title', 'code']),
            'members' => $m->can('people.manage') ? WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->with('user:id,name')->get()->map(fn ($x) => ['user_id' => $x->user_id, 'name' => $x->user?->name])->values() : []]]);
    }

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.view');

        return response()->json(['data' => $this->people->list($m, $r->validate(['status' => ['nullable', 'in:active,inactive,all']]))]);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->people->show($this->member($r, $workshop, 'people.view'), $id)]);
    }

    public function save(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['name' => [$id ? 'sometimes' : 'required', 'string', 'min:2', 'max:120'], 'kind' => ['nullable', 'in:staff,outsourced'],
            'job_role' => [$id ? 'sometimes' : 'required', 'in:'.implode(',', array_keys(McCatalog::JOB_ROLES))], 'user_id' => ['nullable', 'integer'], 'document' => ['nullable', 'string', 'max:20'],
            'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:160'], 'hired_on' => ['nullable', 'date'], 'terminated_on' => ['nullable', 'date'],
            'status' => ['nullable', 'in:active,inactive'], 'hourly_cost_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'payroll_ref' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $e = $this->people->save($m, $id, $d);

        return response()->json(['data' => ['id' => $e->id, 'code' => $e->code]], $id ? 200 : 201);
    }

    public function import(Request $r, int $workshop): JsonResponse
    {
        return response()->json(['data' => ['created' => $this->people->importMembers($this->member($r, $workshop, 'people.manage'))]]);
    }

    // ------------------------------------------------------------------ horas

    public function entries(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $f = $r->validate(['employee_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:pending,approved,rejected'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'mine' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->people->entries($m, $f, ! empty($f['mine']) || ! $m->can('people.view'))]);
    }

    public function logTime(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $d = $r->validate(['employee_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'production_order_id' => ['nullable', 'integer'],
            'stage' => ['required', 'in:'.implode(',', array_keys(McCatalog::WORK_STAGES))], 'work_date' => ['required', 'date_format:Y-m-d'],
            'started_at' => ['nullable', 'date_format:H:i', 'required_with:ended_at'], 'ended_at' => ['nullable', 'date_format:H:i', 'required_with:started_at'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:960'], 'note' => ['nullable', 'string', 'max:300']]);
        $t = $this->people->logTime($m, $d);

        return response()->json(['data' => ['id' => $t->id, 'minutes' => $t->minutes, 'status' => $t->status]], 201);
    }

    public function decide(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['ids' => ['required', 'array', 'min:1', 'max:500'], 'ids.*' => ['integer'], 'approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => ['updated' => $this->people->decide($m, $d['ids'], $d['approve'], $d['note'] ?? null)]]);
    }

    public function deleteEntry(Request $r, int $workshop, int $id): JsonResponse
    {
        $this->people->deleteEntry($this->member($r, $workshop, null), $id);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function productivity(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.view');
        $d = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d', 'after_or_equal:from']]);
        if ((strtotime($d['to']) - strtotime($d['from'])) / 86400 > 370) {
            throw new TrackingException('period_too_long', 'Escolha até um ano.', 422);
        }

        return response()->json(['data' => $this->people->productivity($m, $d['from'], $d['to'])]);
    }

    // ------------------------------------------------------------------ bonificações

    public function addBonus(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['kind' => ['nullable', 'in:bonus,commission'], 'description' => ['required', 'string', 'min:3', 'max:200'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'month' => ['required', 'date_format:Y-m']]);

        return response()->json(['data' => ['id' => $this->people->addBonus($m, $id, $d)->id]], 201);
    }

    public function postBonus(Request $r, int $workshop, int $bonus): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $this->needFinance($m);
        $d = $r->validate(['due_on' => ['required', 'date']]);

        return response()->json(['data' => ['transaction_id' => $this->people->postBonus($m, $bonus, $d['due_on'])->transaction_id]]);
    }

    public function cancelBonus(Request $r, int $workshop, int $bonus): JsonResponse
    {
        $this->people->cancelBonus($this->member($r, $workshop, 'people.manage'), $bonus);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ despesas

    public function claims(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $f = $r->validate(['employee_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:submitted,approved,rejected,posted'], 'mine' => ['nullable', 'boolean']]);
        if (! empty($f['mine']) || ! $m->can('people.view')) {
            $mine = $this->people->mine($m);
            $f['employee_id'] = $mine?->id ?? -1;
        }

        return response()->json(['data' => $this->people->claimsOf($m->workshop_id, $f)]);
    }

    public function submitClaim(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $d = $r->validate(['employee_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'category' => ['required', 'in:'.implode(',', array_keys(McCatalog::EXPENSE_CATEGORIES))],
            'description' => ['required', 'string', 'min:3', 'max:200'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:10000000'], 'spent_on' => ['required', 'date_format:Y-m-d'],
            'receipt' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:10240']]);

        return response()->json(['data' => ['id' => $this->people->submitClaim($m, $d, $r->file('receipt'))->id]], 201);
    }

    public function decideClaim(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'string', 'max:300']]);
        $this->people->decideClaim($m, $id, $d['approve'], $d['note'] ?? null);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function postClaim(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $this->needFinance($m);
        $d = $r->validate(['due_on' => ['required', 'date']]);

        return response()->json(['data' => ['transaction_id' => $this->people->postClaim($m, $id, $d['due_on'])->transaction_id]]);
    }

    public function claimReceipt(Request $r, int $workshop, int $id): Response
    {
        $c = $this->people->claimReceipt($this->member($r, $workshop, null), $id);

        return PrivateFiles::respond($c->receipt_disk, $c->receipt_path, "comprovante-{$c->id}.".pathinfo($c->receipt_path, PATHINFO_EXTENSION), null, true);
    }

    // ------------------------------------------------------------------ documentos e treinamentos

    public function addDocument(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['kind' => ['required', 'in:contract,id,aso,certificate,other'], 'name' => ['nullable', 'string', 'max:120'], 'expires_on' => ['nullable', 'date'],
            'file' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240']]);

        return response()->json(['data' => ['id' => $this->people->addDocument($m, $id, $d, $r->file('file'))->id]], 201);
    }

    public function document(Request $r, int $workshop, int $doc): Response
    {
        $m = $this->member($r, $workshop, 'people.view');
        $d = EmployeeDocument::where('workshop_id', $m->workshop_id)->findOrFail($doc);

        return PrivateFiles::respond($d->disk, $d->path, $d->name.'.'.pathinfo($d->path, PATHINFO_EXTENSION), $d->mime, true);
    }

    public function deleteDocument(Request $r, int $workshop, int $doc): JsonResponse
    {
        $this->people->deleteDocument($this->member($r, $workshop, 'people.manage'), $doc);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function addTraining(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['title' => ['required', 'string', 'min:2', 'max:120'], 'provider' => ['nullable', 'string', 'max:120'], 'completed_on' => ['required', 'date', 'before_or_equal:today'],
            'expires_on' => ['nullable', 'date', 'after:completed_on'], 'hours' => ['nullable', 'integer', 'min:1', 'max:2000'], 'notes' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => ['id' => $this->people->addTraining($m, $id, $d)->id]], 201);
    }

    public function deleteTraining(Request $r, int $workshop, int $training): JsonResponse
    {
        $this->people->deleteTraining($this->member($r, $workshop, 'people.manage'), $training);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function payroll(Request $r, int $workshop)
    {
        $m = $this->member($r, $workshop, 'people.manage');
        $d = $r->validate(['month' => ['required', 'date_format:Y-m'], 'format' => ['nullable', 'in:json,csv']]);
        $p = $this->people->payroll($m, $d['month']);
        if (($d['format'] ?? 'json') === 'csv') {
            return response($p['csv'], 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"folha-{$d['month']}.csv\""]);
        }
        unset($p['csv']);

        return response()->json(['data' => $p]);
    }

    // ------------------------------------------------------------------ portal do cliente

    public function portal(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->portal->overview($r->user()->id)]);
    }

    public function manual(Request $r, int $orderId): JsonResponse
    {
        return response()->json(['data' => $this->portal->manual($r->user()->id, $orderId)]);
    }

    public function contract(Request $r, int $contractId): JsonResponse
    {
        return response()->json(['data' => $this->portal->contractView($r->user()->id, $contractId)]);
    }

    public function signContract(Request $r, int $contractId): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'document' => ['required', 'string', 'max:20'], 'accept' => ['accepted']]);
        if (! in_array(strlen(preg_replace('/\D/', '', $d['document'])), [11, 14], true)) {
            throw new TrackingException('bad_document', 'CPF ou CNPJ inválido.', 422);
        }
        $k = $this->portal->contract($r->user()->id, $contractId);

        return response()->json(['data' => app(ContractService::class)->signByAccount($k, $r->user()->id, $d + ['ip' => $r->ip(), 'user_agent' => (string) $r->userAgent()])]);
    }
}
