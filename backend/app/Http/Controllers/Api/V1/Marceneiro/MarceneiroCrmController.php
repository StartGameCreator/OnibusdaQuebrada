<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\CrmService;
use App\Domains\Marcenaria\Models\CrmActivity;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** CRM (ADR-075): funis, negócios, atividades e cliente 360°. Ver: leads.view ou customers.view; mexer: leads.manage ou customers.manage. */
class MarceneiroCrmController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly CrmService $crm) {}

    private function member(Request $r, int $w, bool $manage): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, null);
        $this->access->requireModule($m->workshop, 'crm');
        $ok = $manage ? ($m->can('leads.manage') || $m->can('customers.manage')) : ($m->can('leads.view') || $m->can('customers.view'));
        if (! $ok) {
            throw new TrackingException('forbidden', 'Seu acesso não inclui o CRM.', 403);
        }

        return $m;
    }

    public function pipelines(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, false);

        return response()->json(['data' => $this->crm->pipelines($m->workshop_id), 'meta' => ['sources' => McCatalog::LEAD_SOURCES, 'activity_kinds' => McCatalog::CRM_ACTIVITY_KINDS]]);
    }

    public function savePipeline(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, true);
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'stages' => ['required', 'array', 'min:2', 'max:20'], 'stages.*.id' => ['nullable', 'integer'],
            'stages.*.name' => ['required', 'string', 'min:2', 'max:60'], 'stages.*.kind' => ['required', 'in:open,won,lost']]);

        return response()->json(['data' => ['id' => $this->crm->savePipeline($m, $d, $id)->id]], $id ? 200 : 201);
    }

    public function board(Request $r, int $workshop, int $pipeline): JsonResponse
    {
        $m = $this->member($r, $workshop, false);
        $d = $r->validate(['owner_user_id' => ['nullable', 'integer'], 'source' => ['nullable', Rule::in(array_keys(McCatalog::LEAD_SOURCES))], 'q' => ['nullable', 'string', 'max:80']]);

        return response()->json(['data' => $this->crm->board($m->workshop_id, $pipeline, $d)]);
    }

    public function saveDeal(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, true);
        $d = $r->validate(['title' => [$id ? 'sometimes' : 'required', 'string', 'min:2', 'max:160'], 'value_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'source' => ['nullable', Rule::in(array_keys(McCatalog::LEAD_SOURCES))], 'customer_id' => ['nullable', 'integer'], 'quote_request_id' => ['nullable', 'integer'],
            'project_id' => ['nullable', 'integer'], 'owner_user_id' => ['nullable', 'integer'], 'expected_close_on' => ['nullable', 'date'], 'lost_reason' => ['nullable', 'string', 'max:300'],
            'pipeline_id' => ['nullable', 'integer'], 'stage_id' => ['nullable', 'integer']]);
        $deal = $this->crm->saveDeal($m, $d, $id);

        return response()->json(['data' => ['id' => $deal->id]], $id ? 200 : 201);
    }

    public function moveDeal(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, true);
        $d = $r->validate(['stage_id' => ['required', 'integer'], 'position' => ['nullable', 'integer', 'min:0', 'max:100000'], 'lost_reason' => ['nullable', 'string', 'max:300']]);
        $this->crm->move($m, $id, $d['stage_id'], $d['position'] ?? 0, $d['lost_reason'] ?? null);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function importLeads(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, true);

        return response()->json(['data' => ['imported' => $this->crm->importLeads($m)]]);
    }

    public function activities(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, false);
        $d = $r->validate(['deal_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->crm->activities($m->workshop_id, $d['deal_id'] ?? null, $d['customer_id'] ?? null)]);
    }

    public function addActivity(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, true);
        $d = $r->validate(['deal_id' => ['nullable', 'integer'], 'customer_id' => ['nullable', 'integer'], 'kind' => ['required', Rule::in(array_keys(McCatalog::CRM_ACTIVITY_KINDS))],
            'body' => ['required', 'string', 'min:2', 'max:3000'], 'due_at' => ['nullable', 'date']]);

        return response()->json(['data' => ['id' => $this->crm->addActivity($m, $d)->id]], 201);
    }

    public function doneActivity(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, true);
        CrmActivity::where('workshop_id', $m->workshop_id)->findOrFail($id)->update(['done_at' => now()]);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function customer(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, false);

        return response()->json(['data' => $this->crm->customer360($m, $id)]);
    }
}
