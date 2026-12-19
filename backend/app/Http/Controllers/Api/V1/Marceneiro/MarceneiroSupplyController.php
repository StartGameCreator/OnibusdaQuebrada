<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Models\Rfq;
use App\Domains\Marcenaria\Models\Supplier;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Services\ChargeService;
use App\Domains\Marcenaria\Services\SupplyService;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** ADR-068: área do fornecedor e cotações da marcenaria. */
class MarceneiroSupplyController extends Controller
{
    public function __construct(private readonly SupplyService $supply, private readonly WorkshopAccess $access) {}

    private function supplier(Request $r): Supplier
    {
        return $this->supply->mine($r->user()) ?? throw new TrackingException('no_supplier', 'Cadastre-se como fornecedor primeiro.', 404);
    }

    // ------------------------------------------------------------------ fornecedor

    public function me(Request $r): JsonResponse
    {
        $s = $this->supply->mine($r->user());

        return response()->json(['data' => $s?->load('municipality')->toApiArray(false, true), 'kinds' => McCatalog::SUPPLIER_KINDS]);
    }

    public function save(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'kinds' => ['required', 'array', 'min:1', 'max:9'], 'kinds.*' => [Rule::in(array_keys(McCatalog::SUPPLIER_KINDS))],
            'about' => ['nullable', 'string', 'max:1000'], 'document' => ['nullable', 'string', 'max:20'], 'contact_phone' => ['nullable', 'string', 'max:20'],
            'contact_email' => ['nullable', 'email', 'max:160'], 'website' => ['nullable', 'url', 'max:200'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'coverage' => ['nullable', 'array', 'max:27'], 'coverage.*' => ['string', 'size:2']]);
        $new = ! $this->supply->mine($r->user());
        $s = $this->supply->save($r->user(), $d);

        return response()->json(['data' => $s->load('municipality')->toApiArray(false, true)], $new ? 201 : 200);
    }

    public function open(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->supply->openFor($this->supplier($r)), 'history' => $this->supply->history($this->supplier($r))]);
    }

    public function showForSupplier(Request $r, int $id): JsonResponse
    {
        $s = $this->supplier($r);

        return response()->json(['data' => $this->supply->view($this->supply->supplierRfq($s, $id), false, $s)]);
    }

    public function respond(Request $r, int $id): JsonResponse
    {
        $s = $this->supplier($r);
        $d = $r->validate(['items' => ['required', 'array', 'max:500'], 'items.*.unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:1000000000'],
            'items.*.available' => ['nullable', 'boolean'], 'items.*.note' => ['nullable', 'string', 'max:120'], 'delivery_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'], 'notes' => ['nullable', 'string', 'max:1000']]);
        $resp = $this->supply->respond($s, $this->supply->supplierRfq($s, $id), $r->user(), $d);

        return response()->json(['data' => ['id' => $resp->id, 'total_cents' => (int) $resp->total_cents]], 201);
    }

    public function withdraw(Request $r, int $id): JsonResponse
    {
        $s = $this->supplier($r);
        $this->supply->withdraw($s, $this->supply->supplierRfq($s, $id), $r->user());

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ marcenaria

    private function rfq(Request $r, int $w, int $id): array
    {
        $m = $this->access->member($r->user(), $w, 'catalog.manage');

        return [$m, Rfq::where('workshop_id', $m->workshop_id)->findOrFail($id)];
    }

    public function directory(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'catalog.manage');
        $uf = $r->query('uf') ?: Workshop::with('municipality')->find($m->workshop_id)?->municipality?->uf;

        return response()->json(['data' => $this->supply->directory($r->query('kind'), $r->boolean('todos') ? null : $uf), 'kinds' => McCatalog::SUPPLIER_KINDS, 'uf' => $uf]);
    }

    public function index(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'catalog.manage');
        $list = Rfq::where('workshop_id', $m->workshop_id)->withCount(['responses' => fn ($q) => $q->where('status', '!=', 'withdrawn')])->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $list->map(fn ($x) => ['id' => $x->id, 'code' => $x->code, 'title' => $x->title, 'status' => $x->status, 'open' => $x->isOpen(),
            'items' => count($x->items ?? []), 'responses' => $x->responses_count, 'closes_at' => $x->closes_at?->toIso8601String(), 'received_at' => $x->received_at?->toIso8601String(),
            'created_at' => $x->created_at?->toIso8601String()])]);
    }

    public function store(Request $r, int $workshop): JsonResponse
    {
        $m = $this->access->member($r->user(), $workshop, 'catalog.manage');
        $d = $r->validate(['title' => ['required', 'string', 'min:3', 'max:120'], 'project_id' => ['nullable', 'integer'], 'only' => ['nullable', 'array'], 'only.*' => ['in:sheet,edge,hardware'],
            'items' => ['required_without:project_id', 'array', 'max:200'], 'items.*.name' => ['required', 'string', 'max:160'], 'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'items.*.unit' => ['nullable', 'string', 'max:10'], 'kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::in(array_keys(McCatalog::SUPPLIER_KINDS))],
            'supplier_ids' => ['nullable', 'array', 'max:30'], 'supplier_ids.*' => ['integer'], 'closes_at' => ['required', 'date', 'after:now', 'before:+61 days'],
            'notes' => ['nullable', 'string', 'max:1000']]);
        $w = Workshop::with('municipality')->findOrFail($m->workshop_id);
        $rfq = app(ChargeService::class)->run('rfq_create', $w, $r->user(), null, fn () => $this->supply->create($w, $r->user(), $d));

        return response()->json(['data' => $this->supply->view($rfq, true)], 201);
    }

    public function show(Request $r, int $workshop, int $id): JsonResponse
    {
        [, $rfq] = $this->rfq($r, $workshop, $id);

        return response()->json(['data' => $this->supply->view($rfq, true)]);
    }

    public function accept(Request $r, int $workshop, int $id): JsonResponse
    {
        [, $rfq] = $this->rfq($r, $workshop, $id);
        $d = $r->validate(['response_id' => ['required', 'integer'], 'due_on' => ['required', 'date']]);

        return response()->json(['data' => $this->supply->view($this->supply->accept($rfq, (int) $d['response_id'], $d['due_on'], $r->user()), true)]);
    }

    public function receive(Request $r, int $workshop, int $id): JsonResponse
    {
        [, $rfq] = $this->rfq($r, $workshop, $id);
        $out = $this->supply->receive($rfq, $r->user());

        return response()->json(['data' => $this->supply->view($rfq->refresh(), true), 'stock' => $out]);
    }

    public function cancel(Request $r, int $workshop, int $id): JsonResponse
    {
        [, $rfq] = $this->rfq($r, $workshop, $id);

        return response()->json(['data' => $this->supply->view($this->supply->cancel($rfq, $r->user()), true)]);
    }
}
