<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\CostingService;
use App\Domains\Marcenaria\Erp\FinanceService;
use App\Domains\Marcenaria\Erp\ReconciliationService;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Financeiro (ADR-078): ver com finance.view, lançar/baixar/estornar com finance.manage; custeio com costs.view. */
class MarceneiroFinanceController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly FinanceService $fin, private readonly ReconciliationService $rec, private readonly CostingService $cost) {}

    private function member(Request $r, int $w, string $perm): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, 'finance');

        return $m;
    }

    private const TX = ['description' => ['string', 'max:200'], 'amount_cents' => ['integer', 'min:1', 'max:10000000000'], 'due_on' => ['date'], 'competence_on' => ['nullable', 'date'],
        'chart_account_id' => ['nullable', 'integer'], 'cost_center_id' => ['nullable', 'integer'], 'account_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'],
        'counterparty' => ['nullable', 'string', 'max:120'], 'document' => ['nullable', 'string', 'max:40'], 'notes' => ['nullable', 'string', 'max:500']];

    public function catalogs(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $this->fin->materialize($m->workshop_id);

        return response()->json(['data' => $this->fin->catalogs($m->workshop_id) + ['recurrences' => $this->fin->recurrences($m->workshop_id)]]);
    }

    public function saveChart(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['code' => [$req, 'string', 'max:12', 'regex:/^[0-9.]+$/'], 'name' => [$req, 'string', 'max:80'], 'dre_group' => [$req, 'in:revenue,deductions,cost,expense,financial,off'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->fin->saveChart($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function saveCenter(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['code' => [$req, 'string', 'max:12'], 'name' => [$req, 'string', 'max:80'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->fin->saveCenter($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function saveAccount(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['kind' => [$req, 'in:bank,cash,wallet,mercadopago,card'], 'name' => [$req, 'string', 'max:80'], 'bank_code' => ['nullable', 'string', 'max:8'],
            'number_masked' => ['nullable', 'string', 'max:30'], 'opening_balance_cents' => ['nullable', 'integer', 'min:-10000000000', 'max:10000000000'], 'opening_on' => ['nullable', 'date'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->fin->saveAccount($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['kind' => ['nullable', 'in:receivable,payable'], 'state' => ['nullable', 'in:open,overdue,forecast,settled,cancelled'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'],
            'chart_account_id' => ['nullable', 'integer'], 'cost_center_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:60']]);

        return response()->json(['data' => $this->fin->list($m->workshop_id, $d)]);
    }

    public function create(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $rules = array_map(fn ($x) => array_merge(['sometimes'], $x), self::TX);
        $d = $r->validate(['kind' => ['required', 'in:receivable,payable'], 'installments' => ['nullable', 'integer', 'min:1', 'max:48']] + array_merge($rules, [
            'description' => ['required', 'string', 'max:200'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:10000000000'], 'due_on' => ['required', 'date']]));

        return response()->json(['data' => ['ids' => $this->fin->create($m, $d)]], 201);
    }

    public function update(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $this->fin->update($m, $id, $r->validate(array_map(fn ($x) => array_merge(['sometimes'], $x), self::TX)));

        return response()->json(['data' => ['ok' => true]]);
    }

    public function settle(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['account_id' => ['required', 'integer'], 'cash_cents' => ['required', 'integer', 'min:0', 'max:10000000000'], 'interest_cents' => ['nullable', 'integer', 'min:0'],
            'discount_cents' => ['nullable', 'integer', 'min:0'], 'on' => ['nullable', 'date', 'before_or_equal:today']]);
        $t = $this->fin->settle($m, $id, $d);

        return response()->json(['data' => ['status' => $t->status, 'paid_principal_cents' => (int) $t->paid_principal_cents]]);
    }

    public function reverse(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);

        return response()->json(['data' => ['status' => $this->fin->reverse($m, $id, $d['reason'])->status]]);
    }

    public function cancel(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300']]);

        return response()->json(['data' => ['status' => $this->fin->cancel($m, $id, $d['reason'])->status]]);
    }

    public function transfer(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['from_account_id' => ['required', 'integer'], 'to_account_id' => ['required', 'integer'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:10000000000'],
            'on' => ['nullable', 'date'], 'note' => ['nullable', 'string', 'max:120']]);

        return response()->json(['data' => ['id' => $this->fin->transfer($m, $d)]], 201);
    }

    public function statement(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return response()->json(['data' => $this->fin->statement($m, $id, $d['from'], $d['to'])]);
    }

    public function saveRecurrence(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['kind' => [$req, 'in:receivable,payable'], 'description' => [$req, 'string', 'max:200'], 'amount_cents' => [$req, 'integer', 'min:1', 'max:10000000000'],
            'chart_account_id' => ['nullable', 'integer'], 'cost_center_id' => ['nullable', 'integer'], 'counterparty' => ['nullable', 'string', 'max:120'],
            'frequency' => [$req, 'in:weekly,monthly,yearly'], 'next_on' => [$req, 'date'], 'ends_on' => ['nullable', 'date'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->fin->saveRecurrence($m, $id, $d)->id]], $id ? 200 : 201);
    }

    public function renegotiate(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['ids' => ['required', 'array', 'min:1', 'max:100'], 'ids.*' => ['integer'], 'installments' => ['required', 'integer', 'min:1', 'max:48'],
            'first_due_on' => ['required', 'date', 'after_or_equal:today'], 'new_total_cents' => ['nullable', 'integer', 'min:1', 'max:10000000000'], 'note' => ['nullable', 'string', 'max:500']]);

        return response()->json(['data' => $this->fin->renegotiate($m, $d)], 201);
    }

    public function delinquency(Request $r, int $workshop): JsonResponse
    {
        return response()->json(['data' => $this->fin->delinquency($this->member($r, $workshop, 'finance.view')->workshop_id)]);
    }

    public function cashflow(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['days' => ['nullable', 'integer', 'min:7', 'max:365']]);

        return response()->json(['data' => $this->fin->cashflow($m->workshop_id, (int) ($d['days'] ?? 90))]);
    }

    public function dre(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'], 'basis' => ['required', 'in:competence,cash'], 'cost_center_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->fin->dre($m->workshop_id, $d['from'], $d['to'], $d['basis'], $d['cost_center_id'] ?? null)]);
    }

    public function commissions(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return response()->json(['data' => $this->fin->commissions($m->workshop_id, $d['from'], $d['to'])]);
    }

    public function payCommissions(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date'], 'due_on' => ['required', 'date'], 'rows' => ['required', 'array', 'min:1', 'max:100'],
            'rows.*.user_id' => ['required', 'integer'], 'rows.*.rate_bp' => ['required', 'integer', 'min:1', 'max:5000']]);

        return response()->json(['data' => ['ids' => $this->fin->payCommissions($m, $d)]], 201);
    }

    public function import(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['account_id' => ['required', 'integer'], 'source' => ['required', 'in:ofx,csv,mercadopago'], 'file' => ['required', 'file', 'max:5120'],
            'map' => ['required_if:source,csv', 'nullable', 'array'], 'map.date' => ['required_if:source,csv', 'integer', 'min:0'], 'map.description' => ['required_if:source,csv', 'integer', 'min:0'],
            'map.amount' => ['nullable', 'integer', 'min:0'], 'map.credit' => ['nullable', 'integer', 'min:0'], 'map.debit' => ['nullable', 'integer', 'min:0'], 'map.document' => ['nullable', 'integer', 'min:0']]);
        $map = isset($d['map']) ? array_map(fn ($v) => $v === null ? null : (int) $v, array_filter($d['map'], fn ($v) => $v !== null && $v !== '')) : null;

        return response()->json(['data' => $this->rec->import($m, (int) $d['account_id'], $d['source'], $r->file('file'), $map)], 201);
    }

    public function statements(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->rec->statements($this->member($r, $workshop, 'finance.view'), $id)]);
    }

    public function lines(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.view');
        $d = $r->validate(['status' => ['nullable', 'in:unmatched,matched,ignored']]);

        return response()->json(['data' => $this->rec->lines($m, $id, $d['status'] ?? 'unmatched')]);
    }

    public function reconcile(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        $d = $r->validate(['action' => ['required', 'in:match,create,transfer,ignore,restore'], 'transaction_id' => ['required_if:action,match', 'integer'],
            'chart_account_id' => ['required_if:action,create', 'integer'], 'cost_center_id' => ['nullable', 'integer'], 'description' => ['nullable', 'string', 'max:200'],
            'to_account_id' => ['required_if:action,transfer', 'integer']]);

        return response()->json(['data' => $this->rec->reconcile($m, $id, $d)]);
    }

    public function costing(Request $r, int $workshop, int $project): JsonResponse
    {
        $m = $this->member($r, $workshop, 'costs.view');

        return response()->json(['data' => $this->cost->project($m->workshop_id, $project), 'meta' => ['settings' => $this->cost->settings($m->workshop_id)]]);
    }

    public function profitability(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'costs.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return response()->json(['data' => $this->cost->profitability($m->workshop_id, $d['from'], $d['to']), 'meta' => ['settings' => $this->cost->settings($m->workshop_id)]]);
    }

    public function costingSettings(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'finance.manage');
        if (! $m->can('costs.view')) {
            abort(403);
        }
        $d = $r->validate(['energy_kwh_cents' => ['nullable', 'integer', 'min:1', 'max:100000'], 'overhead_bp' => ['nullable', 'integer', 'min:0', 'max:20000']]);

        return response()->json(['data' => $this->cost->saveSettings($m, $d)]);
    }
}
