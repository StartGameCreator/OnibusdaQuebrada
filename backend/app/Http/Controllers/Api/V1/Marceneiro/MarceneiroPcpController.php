<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\PcpService;
use App\Domains\Marcenaria\Erp\TraceService;
use App\Domains\Marcenaria\Models\ProductionOrder;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** PCP e rastreio por peça (ADR-077). Ver: production.view; apontar, programar e configurar: production.manage. */
class MarceneiroPcpController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly PcpService $pcp, private readonly TraceService $trace) {}

    private function member(Request $r, int $w, string $perm): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, 'production');

        return $m;
    }

    private const STAGES = 'backlog,cutting,edging,drilling,assembly_prep,finishing,ready,delivered';

    public function meta(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');

        return response()->json(['data' => ['types' => $this->pcp->types($m->workshop_id), 'settings' => $this->pcp->settings($m->workshop_id), 'stages' => McCatalog::PRODUCTION_STAGES,
            'piece_steps' => McCatalog::PIECE_STEPS, 'quality_kinds' => array_map(fn ($k) => $k[0], McCatalog::QUALITY_KINDS), 'statuses' => PcpService::OP_STATUSES,
            'nc_causes' => McCatalog::NC_CAUSES, 'machine_types' => McCatalog::MACHINE_TYPES]]);
    }

    public function saveType(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['name' => [$id ? 'sometimes' : 'required', 'string', 'max:60'], 'stage' => ['nullable', 'in:'.self::STAGES], 'piece_step' => ['nullable', 'in:'.implode(',', array_keys(McCatalog::PIECE_STEPS))],
            'position' => ['nullable', 'integer', 'min:0', 'max:65000'], 'default_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'], 'default_work_center_id' => ['nullable', 'integer'],
            'checklist' => ['nullable', 'array', 'max:30'], 'checklist.*' => ['string', 'max:160'], 'quality_kind' => ['nullable', 'in:'.implode(',', array_keys(McCatalog::QUALITY_KINDS))],
            'default_on' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean']]);
        $t = $this->pcp->saveType($m, $id, $d);

        return response()->json(['data' => ['id' => $t->id]], $id ? 200 : 201);
    }

    public function saveSettings(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['workdays' => ['required', 'array', 'min:1', 'max:7'], 'workdays.*' => ['integer', 'between:1,7'], 'day_start' => ['required', 'date_format:H:i'],
            'day_minutes' => ['required', 'integer', 'min:30', 'max:1440']]);

        return response()->json(['data' => $this->pcp->saveSettings($m, $d)]);
    }

    public function orders(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');

        return response()->json(['data' => $this->pcp->orders($m->workshop_id, $r->validate(['scope' => ['nullable', 'in:open,recent']]))]);
    }

    public function order(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->pcp->order($this->member($r, $workshop, 'production.view'), $id)]);
    }

    public function updateOrder(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['priority' => ['sometimes', 'integer', 'between:1,5'], 'due_on' => ['sometimes', 'nullable', 'date'], 'planned_start' => ['sometimes', 'nullable', 'date'],
            'planned_end' => ['sometimes', 'nullable', 'date', 'after_or_equal:planned_start'], 'notes' => ['sometimes', 'nullable', 'string', 'max:500']]);
        $this->pcp->updateOrder($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function generate(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['type_ids' => ['nullable', 'array', 'max:60'], 'type_ids.*' => ['integer']]);

        return response()->json(['data' => $this->pcp->generate($m, $id, $d['type_ids'] ?? null)], 201);
    }

    public function release(Request $r, int $workshop, int $id): JsonResponse
    {
        $po = $this->pcp->release($this->member($r, $workshop, 'production.manage'), $id);

        return response()->json(['data' => ['released_at' => $po->released_at?->toIso8601String()]]);
    }

    public function addOperation(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['operation_type_id' => ['nullable', 'integer'], 'name' => ['required_without:operation_type_id', 'nullable', 'string', 'max:60'],
            'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000']]);

        return response()->json(['data' => ['id' => $this->pcp->addOperation($m, $id, $d)->id]], 201);
    }

    public function operations(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $d = $r->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'user_id' => ['nullable', 'integer'], 'work_center_id' => ['nullable', 'integer'], 'status' => ['nullable', 'string', 'max:60']]);

        return response()->json(['data' => $this->pcp->operations($m->workshop_id, $d)]);
    }

    public function updateOperation(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['name' => ['sometimes', 'string', 'max:60'], 'assigned_user_id' => ['sometimes', 'nullable', 'integer'], 'work_center_id' => ['sometimes', 'nullable', 'integer'],
            'estimated_minutes' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000'], 'planned_start' => ['sometimes', 'nullable', 'date'], 'planned_end' => ['sometimes', 'nullable', 'date'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'], 'depends_on' => ['sometimes', 'nullable', 'array', 'max:30'], 'depends_on.*' => ['integer'],
            'materials' => ['sometimes', 'nullable', 'array', 'max:50'], 'position' => ['sometimes', 'integer', 'min:0', 'max:65000']]);
        $op = $this->pcp->updateOperation($m, $id, $d);

        return response()->json(['data' => $this->pcp->opArray($op->refresh())]);
    }

    public function act(Request $r, int $workshop, int $id, string $action): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['note' => ['nullable', 'string', 'max:300']]);
        $map = ['iniciar' => 'start', 'pausar' => 'pause', 'retomar' => 'resume', 'concluir' => 'finish', 'reabrir' => 'reopen', 'dispensar' => 'skip'];

        return response()->json(['data' => $this->pcp->opArray($this->pcp->act($m, $id, $map[$action], $d['note'] ?? null))]);
    }

    public function checklist(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['index' => ['required', 'integer', 'min:0'], 'done' => ['required', 'boolean']]);

        return response()->json(['data' => $this->pcp->opArray($this->pcp->checklist($m, $id, $d['index'], $d['done']))]);
    }

    public function addPhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $r->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);

        return response()->json(['data' => ['id' => $this->pcp->addPhoto($m, $id, null, $r->file('photo'))->id]], 201);
    }

    public function photo(Request $r, int $workshop, int $id): BinaryFileResponse
    {
        $p = $this->pcp->photo($this->member($r, $workshop, 'production.view'), $id);

        return response()->file(Storage::disk('local')->path($p->path), ['Content-Type' => 'image/webp', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function schedule(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');

        $d = $r->validate(['apply' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->pcp->schedule($m, (bool) ($d['apply'] ?? false))]);
    }

    public function capacity(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return response()->json(['data' => $this->pcp->capacity($m->workshop_id, $d['from'], $d['to'])]);
    }

    public function pieces(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->trace->pieces($this->member($r, $workshop, 'production.view'), $id)]);
    }

    public function generatePieces(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $po = ProductionOrder::where('workshop_id', $m->workshop_id)->findOrFail($id);

        return response()->json(['data' => ['created' => $this->trace->generate($po)]]);
    }

    public function scan(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['code' => ['required', 'string', 'max:40'], 'step' => ['nullable', 'in:'.implode(',', array_keys(McCatalog::PIECE_STEPS))], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->trace->scan($m, $d['code'], $d['step'] ?? null, $d['note'] ?? null)]);
    }

    public function history(Request $r, int $workshop, string $code): JsonResponse
    {
        return response()->json(['data' => $this->trace->history($this->member($r, $workshop, 'production.view'), $code)]);
    }
}
