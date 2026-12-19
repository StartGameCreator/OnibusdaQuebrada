<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\MachineService;
use App\Domains\Marcenaria\Erp\MrpService;
use App\Domains\Marcenaria\Erp\StockService;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Máquinas e manutenção (machines.manage) e MRP (ver: production.view; compra: purchasing.manage; reserva: production.manage) — ADR-077. */
class MarceneiroMachineController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly MachineService $machines, private readonly MrpService $mrp) {}

    private function member(Request $r, int $w, string $perm, string $module): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, $module);

        return $m;
    }

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view', 'machines');

        return response()->json(['data' => $this->machines->list($m), 'meta' => ['types' => McCatalog::MACHINE_TYPES, 'can_cost' => $m->can('costs.view')]]);
    }

    public function save(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'machines.manage', 'machines');
        $req = $id ? 'sometimes' : 'required';
        $d = $r->validate(['kind' => [$req, 'in:machine,station'], 'type' => [$req, 'in:'.implode(',', array_keys(McCatalog::MACHINE_TYPES))], 'name' => [$req, 'string', 'max:80'],
            'manufacturer' => ['nullable', 'string', 'max:60'], 'model' => ['nullable', 'string', 'max:60'], 'serial' => ['nullable', 'string', 'max:60'], 'capacity_note' => ['nullable', 'string', 'max:200'],
            'restrictions' => ['nullable', 'string', 'max:500'], 'hourly_cost_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'power_kw' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'daily_minutes' => ['nullable', 'integer', 'min:30', 'max:1440'], 'status' => ['nullable', 'in:active,maintenance,inactive'], 'preventive_every_hours' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'integration_note' => ['nullable', 'string', 'max:300']]);
        $c = $this->machines->save($m, $id, $d);

        return response()->json(['data' => ['id' => $c->id]], $id ? 200 : 201);
    }

    public function usage(Request $r, int $workshop, int $id): JsonResponse
    {
        return response()->json(['data' => $this->machines->usage($this->member($r, $workshop, 'production.view', 'machines'), $id)]);
    }

    public function maintenances(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view', 'machines');

        return response()->json(['data' => $this->machines->maintenances($m, $r->validate(['status' => ['nullable', 'in:scheduled,done,cancelled']]))]);
    }

    public function addMaintenance(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'machines.manage', 'machines');
        $d = $r->validate(['work_center_id' => ['required', 'integer'], 'kind' => ['required', 'in:preventive,corrective'], 'due_on' => ['nullable', 'date'],
            'description' => ['required', 'string', 'min:3', 'max:500'], 'stop_machine' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->machines->addMaintenance($m, $d)->id]], 201);
    }

    public function finishMaintenance(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'machines.manage', 'machines');
        $d = $r->validate(['cancel' => ['nullable', 'boolean'], 'cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'], 'downtime_minutes' => ['nullable', 'integer', 'min:0', 'max:1000000'],
            'note' => ['nullable', 'string', 'max:200']]);
        $this->machines->finishMaintenance($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function mrp(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view', 'mrp');

        return response()->json(['data' => $this->mrp->run($m->workshop_id), 'meta' => ['can_purchase' => $m->can('purchasing.manage'), 'can_reserve' => $m->can('production.manage')]]);
    }

    public function mrpPurchase(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'purchasing.manage', 'mrp');
        $d = $r->validate(['rows' => ['required', 'array', 'min:1', 'max:200'], 'rows.*.item_type' => ['required', 'in:material,hardware,product'], 'rows.*.item_id' => ['required', 'integer'],
            'rows.*.quantity' => ['required', 'numeric', 'gt:0'], 'rows.*.vendor_id' => ['required', 'integer'], 'rows.*.unit_cost_cents' => ['nullable', 'integer', 'min:0']]);

        return response()->json(['data' => ['orders' => $this->mrp->purchase($m, $d['rows'])]], 201);
    }

    public function mrpReserve(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage', 'mrp');
        $d = $r->validate(['project_id' => ['required', 'integer'], 'material_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:500']]);

        return response()->json(['data' => app(StockService::class)->reserve($m, $d['project_id'], null, $d['material_id'], $d['quantity'])]);
    }
}
