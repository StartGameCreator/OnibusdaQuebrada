<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Marcenaria\Erp\PurchasingService;
use App\Domains\Marcenaria\Models\PurchaseOrder;
use App\Domains\Marcenaria\Models\PurchaseReceipt;
use App\Domains\Marcenaria\Models\Vendor;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Fornecedores e compras (ADR-076). purchasing.manage para tudo; purchasing.approve para aprovar. */
class MarceneiroPurchasingController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly PurchasingService $buy) {}

    private function member(Request $r, int $w, string $perm = 'purchasing.manage'): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, 'purchasing');

        return $m;
    }

    private function itemRules(string $prefix): array
    {
        return ["{$prefix}.*.item_type" => ['required', 'in:product,material,hardware'], "{$prefix}.*.item_id" => ['required', 'integer'],
            "{$prefix}.*.quantity" => ['required', 'numeric', 'min:0.001', 'max:1000000'], "{$prefix}.*.unit_cost_cents" => ['required', 'integer', 'min:0', 'max:10000000000']];
    }

    public function vendors(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);

        return response()->json(['data' => Vendor::where('workshop_id', $m->workshop_id)->orderByDesc('active')->orderBy('name')->get()->map(fn ($v) => $this->buy->vendorArray($v))]);
    }

    public function saveVendor(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:160'], 'document' => ['nullable', 'string', 'max:20'], 'contact_name' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:160'], 'city' => ['nullable', 'string', 'max:80'], 'payment_terms' => ['nullable', 'string', 'max:120'],
            'lead_time_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:2000'], 'active' => ['nullable', 'boolean'], 'supplier_id' => ['nullable', 'integer', 'exists:mc_suppliers,id']]);
        if (! $r->has('document')) {
            unset($d['document']);
        }

        return response()->json(['data' => $this->buy->vendorArray($this->buy->saveVendor($m, $d, $id))], $id ? 200 : 201);
    }

    public function prices(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['item_type' => ['required', 'in:product,material,hardware'], 'item_id' => ['required', 'integer']]);

        return response()->json(['data' => $this->buy->priceHistory($m->workshop_id, $d['item_type'], $d['item_id'])]);
    }

    public function orders(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $list = PurchaseOrder::where('workshop_id', $m->workshop_id)->with('vendor:id,name')->when($r->query('status'), fn ($q, $s) => $q->where('status', $s))->orderByDesc('id')->limit(200)->get();

        return response()->json(['data' => $list->map(fn ($po) => $this->buy->orderArray($po)), 'meta' => ['can_approve' => $m->can('purchasing.approve')]]);
    }

    public function order(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop);

        return response()->json(['data' => $this->buy->orderArray(PurchaseOrder::where('workshop_id', $m->workshop_id)->with('vendor:id,name')->findOrFail($id), true)]);
    }

    public function saveOrder(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['vendor_id' => ['required', 'integer'], 'warehouse_id' => ['nullable', 'integer'], 'expected_on' => ['nullable', 'date'], 'installments' => ['nullable', 'integer', 'min:1', 'max:24'],
            'first_due_days' => ['nullable', 'integer', 'min:0', 'max:365'], 'notes' => ['nullable', 'string', 'max:2000'], 'items' => ['required', 'array', 'min:1', 'max:300'],
            'items.*.description' => ['nullable', 'string', 'max:200']] + $this->itemRules('items'));

        return response()->json(['data' => $this->buy->orderArray($this->buy->saveOrder($m, $d, $id)->load('vendor'), true)], $id ? 200 : 201);
    }

    public function orderAction(Request $r, int $workshop, int $id, string $action): JsonResponse
    {
        $m = $this->member($r, $workshop, $action === 'aprovar' || $action === 'recusar' ? 'purchasing.approve' : 'purchasing.manage');
        $po = match ($action) {
            'enviar-aprovacao' => $this->buy->submit($m, $id),
            'aprovar' => $this->buy->approve($m, $id, true, null),
            'recusar' => $this->buy->approve($m, $id, false, (string) $r->input('note', '')),
            'enviado' => $this->buy->markSent($m, $id),
            'cancelar' => $this->buy->cancelOrder($m, $id),
            default => throw new TrackingException('not_found', 'Ação inválida.', 404),
        };

        return response()->json(['data' => $this->buy->orderArray($po->load('vendor'), true)]);
    }

    public function nfePreview(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $r->validate(['file' => ['required', 'file', 'max:5120', 'mimetypes:text/xml,application/xml,text/plain']]);

        return response()->json(['data' => $this->buy->nfePreview($m, (string) file_get_contents($r->file('file')->getRealPath()))]);
    }

    public function receive(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['vendor_id' => ['required', 'integer'], 'purchase_order_id' => ['nullable', 'integer'], 'warehouse_id' => ['nullable', 'integer'], 'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.po_item_id' => ['nullable', 'integer'], 'items.*.rejected_quantity' => ['nullable', 'numeric', 'min:0'], 'items.*.lot' => ['nullable', 'string', 'max:40'],
            'items.*.create_sheets' => ['nullable', 'boolean'], 'items.*.vendor_code' => ['nullable', 'string', 'max:60'], 'items.*.conversion' => ['nullable', 'numeric', 'min:0.0001', 'max:100000'],
            'items.*.note' => ['nullable', 'string', 'max:200'], 'nfe' => ['nullable', 'array'], 'nfe.key' => ['nullable', 'string', 'size:44'], 'nfe.number' => ['nullable', 'string', 'max:20'],
            'nfe.duplicates' => ['nullable', 'array', 'max:60'], 'nfe.duplicates.*.number' => ['nullable', 'string', 'max:20'], 'nfe.duplicates.*.due_on' => ['nullable', 'date'], 'nfe.duplicates.*.cents' => ['required_with:nfe.duplicates', 'integer', 'min:1'],
            'installments' => ['nullable', 'integer', 'min:1', 'max:24'], 'first_due_on' => ['nullable', 'date'], 'freight_cents' => ['nullable', 'integer', 'min:0', 'max:100000000'],
            'rating_delivery' => ['nullable', 'integer', 'min:1', 'max:5'], 'rating_quality' => ['nullable', 'integer', 'min:1', 'max:5'], 'notes' => ['nullable', 'string', 'max:2000']] + $this->itemRules('items'));
        $rec = $this->buy->receive($m, $d);

        return response()->json(['data' => ['id' => $rec->id, 'code' => $rec->code, 'total_cents' => (int) $rec->total_cents]], 201);
    }

    public function receipts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $list = PurchaseReceipt::where('workshop_id', $m->workshop_id)->with('items')->orderByDesc('id')->limit(100)->get();
        $vendors = Vendor::whereIn('id', $list->pluck('vendor_id')->unique())->pluck('name', 'id');

        return response()->json(['data' => $list->map(fn ($x) => ['id' => $x->id, 'code' => $x->code, 'vendor' => $vendors[$x->vendor_id] ?? null, 'nfe_number' => $x->nfe_number, 'total_cents' => (int) $x->total_cents,
            'purchase_order_id' => $x->purchase_order_id, 'at' => $x->received_at?->toIso8601String(), 'items' => $x->items->map(fn ($i) => ['id' => $i->id, 'description' => $i->description,
                'quantity' => $i->quantity, 'rejected_quantity' => $i->rejected_quantity, 'returned_quantity' => $i->returned_quantity, 'unit_cost_cents' => (int) $i->unit_cost_cents])])]);
    }

    public function returnToVendor(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['items' => ['required', 'array', 'min:1'], 'items.*.receipt_item_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'reason' => ['required', 'string', 'min:5', 'max:300']]);
        $ret = $this->buy->returnToVendor($m, $id, $d['items'], $d['reason']);

        return response()->json(['data' => ['id' => $ret->id, 'amount_cents' => (int) $ret->amount_cents]], 201);
    }

    public function suggestions(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);

        return response()->json(['data' => $this->buy->suggestions($m->workshop_id)]);
    }

    public function ordersFromSuggestions(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop);
        $d = $r->validate(['rows' => ['required', 'array', 'min:1', 'max:300'], 'rows.*.vendor_id' => ['required', 'integer']] + $this->itemRules('rows'));

        return response()->json(['data' => ['ids' => $this->buy->ordersFromSuggestions($m, $d['rows'])]], 201);
    }
}
