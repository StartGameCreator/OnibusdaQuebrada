<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Erp\StockService;
use App\Domains\Marcenaria\Models\Offcut;
use App\Domains\Marcenaria\Models\Project;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\SheetEvent;
use App\Domains\Marcenaria\Models\StockCount;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Chapas individuais, sobras e inventário (ADR-076). Ver: production.view; mexer: production.manage; perdas e inventário: stock.adjust. */
class MarceneiroStockController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly StockService $stock) {}

    private function member(Request $r, int $w, string $perm, string $module = 'sheets'): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, $module);

        return $m;
    }

    public function sheets(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $d = $r->validate(['material_id' => ['nullable', 'integer'], 'warehouse_id' => ['nullable', 'integer'], 'status' => ['nullable', 'in:'.implode(',', array_keys(StockService::SHEET_STATUSES))], 'q' => ['nullable', 'string', 'max:40']]);

        return response()->json(['data' => $this->stock->sheets($m->workshop_id, $d, $m->can('costs.view'))]);
    }

    public function createSheets(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['material_id' => ['required', 'integer'], 'quantity' => ['required', 'integer', 'min:1', 'max:500'], 'length_mm' => ['nullable', 'integer', 'min:100', 'max:10000'],
            'width_mm' => ['nullable', 'integer', 'min:100', 'max:10000'], 'thickness_mm' => ['nullable', 'integer', 'min:1', 'max:200'], 'manufacturer' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:60'], 'grain' => ['nullable', 'in:none,length,width'], 'lot' => ['nullable', 'string', 'max:40'], 'cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'warehouse_id' => ['nullable', 'integer'], 'location' => ['nullable', 'string', 'max:60'], 'note' => ['nullable', 'string', 'max:200']]);
        if (array_key_exists('cost_cents', $d) && ! $m->can('costs.view')) {
            unset($d['cost_cents']);
        }

        return response()->json(['data' => ['ids' => $this->stock->createSheets($m->workshop_id, $d, $r->user()->id)]], 201);
    }

    public function reserve(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['project_id' => ['required', 'integer'], 'sheet_ids' => ['nullable', 'array', 'max:200'], 'sheet_ids.*' => ['integer'],
            'material_id' => ['required_without:sheet_ids', 'nullable', 'integer'], 'quantity' => ['required_without:sheet_ids', 'nullable', 'integer', 'min:1', 'max:200']]);

        return response()->json(['data' => ['ids' => $this->stock->reserve($m, $d['project_id'], $d['sheet_ids'] ?? null, $d['material_id'] ?? null, $d['quantity'] ?? null)]]);
    }

    public function release(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $this->stock->release($m, $id);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function sheetStatus(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'stock.adjust');
        $d = $r->validate(['status' => ['required', 'in:damaged,discarded,available'], 'note' => ['required', 'string', 'min:3', 'max:300']]);

        return response()->json(['data' => $this->stock->sheetArray($this->stock->setStatus($m, $id, $d['status'], $d['note']))]);
    }

    public function history(Request $r, int $workshop, string $type, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $x = ($type === 'chapa' ? Sheet::class : Offcut::class)::where('workshop_id', $m->workshop_id)->findOrFail($id);
        $ev = SheetEvent::where($type === 'chapa' ? 'sheet_id' : 'offcut_id', $x->id)->orderBy('id')->get();
        $users = User::whereIn('id', $ev->pluck('user_id')->filter()->unique())->pluck('name', 'id');

        return response()->json(['data' => $ev->map(fn ($e) => ['kind' => $e->kind, 'from' => $e->from_status, 'to' => $e->to_status, 'note' => $e->note, 'user' => $users[$e->user_id] ?? null,
            'project_id' => $e->project_id, 'at' => $e->created_at?->toIso8601String()])]);
    }

    public function transfer(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['type' => ['required', 'in:sheet,offcut'], 'id' => ['required', 'integer'], 'warehouse_id' => ['required', 'integer'], 'location' => ['nullable', 'string', 'max:60']]);
        $this->stock->transfer($m, $d['type'], $d['id'], $d['warehouse_id'], $d['location'] ?? null);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function finishCutting(Request $r, int $workshop, int $project): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        Project::where('workshop_id', $m->workshop_id)->findOrFail($project);

        return response()->json(['data' => ['sheets' => $this->stock->finishCutting($m->workshop_id, $project, $r->user()->id)]]);
    }

    public function offcuts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $d = $r->validate(['status' => ['nullable', 'in:available,used,discarded'], 'material_id' => ['nullable', 'integer'], 'warehouse_id' => ['nullable', 'integer'],
            'from' => ['nullable', 'date'], 'to' => ['nullable', 'date']]);

        return response()->json(['data' => $this->stock->offcuts($m->workshop_id, $d, $m->can('costs.view')),
            'savings' => $m->can('costs.view') ? $this->stock->savings($m->workshop_id, $d['from'] ?? now()->subDays(90)->toDateString(), $d['to'] ?? now()->toDateString()) : null]);
    }

    public function updateOffcut(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage');
        $d = $r->validate(['condition' => ['nullable', 'in:good,marks,damaged'], 'location' => ['nullable', 'string', 'max:60'], 'marketplace_listed' => ['nullable', 'boolean'],
            'price_cents' => ['nullable', 'integer', 'min:1', 'max:100000000']]);
        $this->stock->updateOffcut($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function discardOffcut(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'stock.adjust');
        $d = $r->validate(['reason' => ['required', 'string', 'min:3', 'max:300']]);
        $this->stock->discardOffcut($m, $id, $d['reason']);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ---------------------------------------------------------------- inventário

    public function counts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view', 'stock');

        return response()->json(['data' => StockCount::where('workshop_id', $m->workshop_id)->orderByDesc('id')->limit(50)->get()
            ->map(fn ($c) => ['id' => $c->id, 'warehouse_id' => $c->warehouse_id, 'status' => $c->status, 'note' => $c->note, 'created_at' => $c->created_at?->toIso8601String(), 'closed_at' => $c->closed_at?->toIso8601String()])]);
    }

    public function openCount(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'stock.adjust', 'stock');
        $d = $r->validate(['warehouse_id' => ['nullable', 'integer'], 'note' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->stock->countArray($this->stock->openCount($m, $d['warehouse_id'] ?? null, $d['note'] ?? null), $m->can('costs.view'))], 201);
    }

    public function count(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view', 'stock');

        return response()->json(['data' => $this->stock->countArray(StockCount::where('workshop_id', $m->workshop_id)->findOrFail($id), $m->can('costs.view'))]);
    }

    public function setCounts(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.manage', 'stock');
        $d = $r->validate(['items' => ['required', 'array', 'max:5000'], 'items.*.id' => ['required', 'integer'], 'items.*.counted' => ['present', 'nullable', 'numeric', 'min:0', 'max:10000000']]);
        $this->stock->setCounts($m, $id, $d['items']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function closeCount(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'stock.adjust', 'stock');

        return response()->json(['data' => $this->stock->closeCount($m, $id)]);
    }
}
