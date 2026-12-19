<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\PcpService;
use App\Domains\Marcenaria\Erp\QualityService;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Qualidade (ADR-077): ver com production.view; inspecionar, abrir e tratar não conformidades com quality.manage. */
class MarceneiroQualityController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly QualityService $quality) {}

    private function member(Request $r, int $w, string $perm): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, 'quality');

        return $m;
    }

    private function causes(): string
    {
        return 'in:'.implode(',', array_keys(McCatalog::NC_CAUSES));
    }

    public function checklists(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');

        return response()->json(['data' => $this->quality->checklists($m->workshop_id), 'meta' => ['causes' => McCatalog::NC_CAUSES]]);
    }

    public function saveChecklist(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['name' => ['nullable', 'string', 'max:80'], 'items' => ['required', 'array', 'min:1', 'max:40'], 'items.*' => ['string', 'max:160'], 'active' => ['nullable', 'boolean']]);
        $this->quality->saveChecklist($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function inspect(Request $r, int $workshop, int $po): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['kind' => ['required', 'in:'.implode(',', array_keys(McCatalog::QUALITY_KINDS))], 'operation_id' => ['nullable', 'integer'], 'piece_id' => ['nullable', 'integer'],
            'results' => ['required', 'array', 'min:1', 'max:40'], 'results.*.label' => ['required', 'string', 'max:160'], 'results.*.ok' => ['required', 'boolean'],
            'results.*.note' => ['nullable', 'string', 'max:300'], 'cause' => ['nullable', $this->causes()], 'severity' => ['nullable', 'in:low,medium,high']]);

        return response()->json(['data' => $this->quality->inspect($m, $po, $d)], 201);
    }

    public function list(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');

        return response()->json(['data' => $this->quality->list($m, $r->validate(['status' => ['nullable', 'in:open,rework,closed'], 'cause' => ['nullable', $this->causes()]]))]);
    }

    public function create(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['production_order_id' => ['required', 'integer'], 'operation_id' => ['nullable', 'integer'], 'piece_id' => ['nullable', 'integer'], 'cause' => ['required', $this->causes()],
            'severity' => ['nullable', 'in:low,medium,high'], 'description' => ['required', 'string', 'min:5', 'max:1000'], 'scrap_piece' => ['nullable', 'boolean'],
            'extra_cost_cents' => ['nullable', 'integer', 'min:0', 'max:100000000']]);

        return response()->json(['data' => ['id' => $this->quality->create($m, $d)->id]], 201);
    }

    public function update(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['cause' => ['sometimes', $this->causes()], 'severity' => ['sometimes', 'in:low,medium,high'], 'description' => ['sometimes', 'string', 'min:5', 'max:1000'],
            'scrap_piece' => ['sometimes', 'boolean'], 'extra_cost_cents' => ['sometimes', 'integer', 'min:0', 'max:100000000']]);
        $this->quality->update($m, $id, $d);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function rework(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['name' => ['nullable', 'string', 'max:40'], 'work_center_id' => ['nullable', 'integer'], 'estimated_minutes' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'assigned_user_id' => ['nullable', 'integer']]);
        if (! empty($d['assigned_user_id']) && ! WorkshopMember::where('workshop_id', $m->workshop_id)->where('user_id', $d['assigned_user_id'])->where('status', 'active')->exists()) {
            throw new TrackingException('not_member', 'Essa pessoa não é da equipe.', 422);
        }

        return response()->json(['data' => ['operation_id' => $this->quality->rework($m, $id, $d)->id]], 201);
    }

    public function close(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $d = $r->validate(['resolution' => ['required', 'string', 'min:5', 'max:1000']]);
        $this->quality->close($m, $id, $d['resolution']);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function addPhoto(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'quality.manage');
        $r->validate(['photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:12288']]);

        return response()->json(['data' => ['id' => app(PcpService::class)->addPhoto($m, null, $id, $r->file('photo'))->id]], 201);
    }

    public function report(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'production.view');
        $d = $r->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from']]);

        return response()->json(['data' => $this->quality->report($m, $d['from'], $d['to'])]);
    }
}
