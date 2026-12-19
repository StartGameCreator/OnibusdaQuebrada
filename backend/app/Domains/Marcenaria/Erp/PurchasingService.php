<?php

namespace App\Domains\Marcenaria\Erp;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\Installments;
use App\Domains\Marcenaria\Engine\NfeParser;
use App\Domains\Marcenaria\Engine\PurchaseNeeds;
use App\Domains\Marcenaria\Engine\SheetCosting;
use App\Domains\Marcenaria\Models\FinancialTransaction;
use App\Domains\Marcenaria\Models\HardwareItem;
use App\Domains\Marcenaria\Models\Inventory;
use App\Domains\Marcenaria\Models\Material;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\PurchaseOrder;
use App\Domains\Marcenaria\Models\PurchaseOrderItem;
use App\Domains\Marcenaria\Models\PurchaseReceipt;
use App\Domains\Marcenaria\Models\PurchaseReceiptItem;
use App\Domains\Marcenaria\Models\PurchaseReturn;
use App\Domains\Marcenaria\Models\Sheet;
use App\Domains\Marcenaria\Models\SheetEvent;
use App\Domains\Marcenaria\Models\Vendor;
use App\Domains\Marcenaria\Models\VendorItem;
use App\Domains\Marcenaria\Models\VendorPrice;
use App\Domains\Marcenaria\Models\Warehouse;
use App\Domains\Marcenaria\Models\Workshop;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Services\OperationsService;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Compras (ADR-076, seção 19): fornecedores da marcenaria, histórico de preço, pedido de compra com aprovação,
 * recebimento parcial/integral com conferência (aceito x recusado), XML da NF-e, entrada automática no estoque
 * (com chapas individuais), custo médio, contas a pagar, devolução ao fornecedor, avaliação e sugestão de compra.
 */
class PurchasingService
{
    public function __construct(private readonly OperationsService $ops, private readonly StockService $stock, private readonly AuditLogger $audit) {}

    private function fail(string $code, string $msg, int $status = 422): never
    {
        throw new TrackingException($code, $msg, $status);
    }

    public static function docHash(string $digits): string
    {
        return hash_hmac('sha256', $digits, (string) config('app.key'));
    }

    /** Item do catálogo da marcenaria: [nome, unidade, integer?]. */
    public function item(int $workshopId, string $type, int $id): array
    {
        $own = fn ($q) => $q->whereNull('workshop_id')->orWhere('workshop_id', $workshopId);

        return match ($type) {
            'product' => ($p = Product::where('workshop_id', $workshopId)->find($id)) ? [$p->name, $p->unit, in_array($p->unit, ['un', 'chapa', 'kit', 'peca'], true)] : $this->fail('not_found', 'Produto não encontrado.', 404),
            'material' => ($m = Material::where($own)->find($id)) ? [$m->name, $m->sale_unit === 'm' ? 'm' : 'chapa', $m->sale_unit !== 'm'] : $this->fail('not_found', 'Material não encontrado.', 404),
            'hardware' => ($h = HardwareItem::where($own)->find($id)) ? [$h->name, 'un', true] : $this->fail('not_found', 'Ferragem não encontrada.', 404),
            default => $this->fail('invalid_item', 'Tipo de item inválido.'),
        };
    }

    // ------------------------------------------------------------------ fornecedores

    public function vendorArray(Vendor $v): array
    {
        return ['id' => $v->id, 'name' => $v->name, 'document_masked' => $v->document_masked, 'contact_name' => $v->contact_name, 'phone' => $v->phone, 'email' => $v->email, 'city' => $v->city,
            'payment_terms' => $v->payment_terms, 'lead_time_days' => $v->lead_time_days, 'notes' => $v->notes, 'active' => $v->active, 'supplier_id' => $v->supplier_id,
            'rating' => $v->rating_count ? round($v->rating_sum / $v->rating_count / 2, 1) : null, 'ratings' => (int) $v->rating_count];
    }

    public function saveVendor(WorkshopMember $m, array $d, ?int $id): Vendor
    {
        $v = $id ? Vendor::where('workshop_id', $m->workshop_id)->findOrFail($id) : new Vendor(['workshop_id' => $m->workshop_id]);
        if (array_key_exists('document', $d)) {
            $doc = preg_replace('/\D/', '', (string) $d['document']) ?: null;
            if ($doc) {
                $type = strlen($doc) === 14 ? 'cnpj' : 'cpf';
                if (! ($type === 'cnpj' ? McCatalog::validCnpj($doc) : McCatalog::validCpf($doc))) {
                    $this->fail('invalid_document', $type === 'cnpj' ? 'CNPJ inválido.' : 'CPF inválido.');
                }
                $hash = self::docHash($doc);
                if (Vendor::where('workshop_id', $m->workshop_id)->where('document_hash', $hash)->when($v->id, fn ($q) => $q->whereKeyNot($v->id))->exists()) {
                    $this->fail('vendor_exists', 'Já existe um fornecedor com este documento.');
                }
                $d += ['document_masked' => McCatalog::maskDocument($type, $doc), 'document_hash' => $hash];
                $d['document'] = $doc;
            } else {
                $d += ['document_masked' => null, 'document_hash' => null];
                $d['document'] = null;
            }
        }
        if (isset($d['phone'])) {
            $d['phone'] = preg_replace('/\D/', '', $d['phone']) ?: null;
        }
        $v->fill($d)->save();
        $this->audit->log('marcenaria.vendor_saved', $v, [], $m->user_id);

        return $v;
    }

    /** Preços pagos por item (mais recentes primeiro) e o menor preço recente por fornecedor. */
    public function priceHistory(int $workshopId, string $type, int $itemId): array
    {
        $rows = VendorPrice::where('workshop_id', $workshopId)->where('item_type', $type)->where('item_id', $itemId)->orderByDesc('recorded_at')->limit(50)->get();
        $names = Vendor::whereIn('id', $rows->pluck('vendor_id')->unique())->pluck('name', 'id');

        return ['history' => $rows->map(fn ($r) => ['vendor' => $names[$r->vendor_id] ?? '—', 'vendor_id' => $r->vendor_id, 'unit_cost_cents' => (int) $r->unit_cost_cents,
            'source' => $r->source, 'at' => $r->recorded_at?->toIso8601String()])->all(),
            'best' => $rows->where('recorded_at', '>=', now()->subDays(180))->groupBy('vendor_id')->map(fn ($g, $vid) => ['vendor_id' => (int) $vid, 'vendor' => $names[$vid] ?? '—',
                'last_cents' => (int) $g->first()->unit_cost_cents, 'min_cents' => (int) $g->min('unit_cost_cents')])->sortBy('last_cents')->values()->all()];
    }

    // ------------------------------------------------------------------ pedidos de compra

    private function nextCode(int $workshopId, string $prefix, string $model): string
    {
        Workshop::whereKey($workshopId)->lockForUpdate()->first();
        $last = $model::where('workshop_id', $workshopId)->orderByDesc('id')->value('code');

        return $prefix.'-'.str_pad((string) (($last && preg_match('/(\d+)$/', $last, $mm) ? (int) $mm[1] : 0) + 1), 6, '0', STR_PAD_LEFT);
    }

    public function saveOrder(WorkshopMember $m, array $d, ?int $id): PurchaseOrder
    {
        $vendor = Vendor::where('workshop_id', $m->workshop_id)->where('active', true)->findOrFail((int) $d['vendor_id']);
        if (! empty($d['warehouse_id'])) {
            Warehouse::where('workshop_id', $m->workshop_id)->findOrFail((int) $d['warehouse_id']);
        }

        return DB::transaction(function () use ($m, $d, $id, $vendor) {
            $po = $id ? PurchaseOrder::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($id)
                : new PurchaseOrder(['workshop_id' => $m->workshop_id, 'code' => $this->nextCode($m->workshop_id, 'PC', PurchaseOrder::class), 'status' => 'draft', 'created_by' => $m->user_id]);
            if ($po->exists && $po->status !== 'draft') {
                $this->fail('not_draft', 'Só pedido em rascunho pode ser editado. Cancele e faça outro.');
            }
            $po->fill(['vendor_id' => $vendor->id, 'warehouse_id' => $d['warehouse_id'] ?? null, 'expected_on' => $d['expected_on'] ?? null, 'installments' => (int) ($d['installments'] ?? 1),
                'first_due_days' => (int) ($d['first_due_days'] ?? 30), 'notes' => $d['notes'] ?? null, 'origin' => $d['origin'] ?? $po->origin])->save();
            PurchaseOrderItem::where('purchase_order_id', $po->id)->delete();
            $total = 0;
            foreach ($d['items'] as $it) {
                [$name, $unit] = $this->item($m->workshop_id, $it['item_type'], (int) $it['item_id']);
                $q = round((float) $it['quantity'], 3);
                $line = (int) round($q * (int) $it['unit_cost_cents']);
                PurchaseOrderItem::create(['purchase_order_id' => $po->id, 'item_type' => $it['item_type'], 'item_id' => (int) $it['item_id'], 'description' => mb_substr($it['description'] ?? $name, 0, 200),
                    'unit' => $unit, 'quantity' => $q, 'unit_cost_cents' => (int) $it['unit_cost_cents'], 'total_cents' => $line]);
                $total += $line;
            }
            $po->update(['total_cents' => $total]);
            $this->audit->log('marcenaria.purchase_order_saved', $po, ['total_cents' => $total], $m->user_id);

            return $po;
        });
    }

    /**
     * Envia para aprovação. Fica aprovado na hora se quem pede pode aprovar ou se o valor está dentro do limite que a
     * gestão definiu (pos_settings.purchase_auto_approve_cents; vazio = toda compra precisa de quem aprova).
     */
    public function submit(WorkshopMember $m, int $id): PurchaseOrder
    {
        $po = PurchaseOrder::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($po->status !== 'draft' || $po->total_cents <= 0) {
            $this->fail('invalid', 'Só rascunho com itens pode ir para aprovação.');
        }
        $limit = $m->workshop->pos_settings['purchase_auto_approve_cents'] ?? null;
        $auto = $m->can('purchasing.approve') || ($limit !== null && $po->total_cents <= (int) $limit);
        $po->update($auto ? ['status' => 'approved', 'approved_by' => $m->user_id, 'approved_at' => now()] : ['status' => 'pending_approval']);
        $this->audit->log('marcenaria.purchase_order_submitted', $po, ['auto_approved' => $auto], $m->user_id);

        return $po;
    }

    public function approve(WorkshopMember $m, int $id, bool $ok, ?string $note): PurchaseOrder
    {
        $po = PurchaseOrder::where('workshop_id', $m->workshop_id)->where('status', 'pending_approval')->findOrFail($id);
        $po->update($ok ? ['status' => 'approved', 'approved_by' => $m->user_id, 'approved_at' => now()]
            : ['status' => 'draft', 'notes' => trim(($po->notes ? $po->notes."\n" : '').'Recusado: '.($note ?: 'sem motivo'))]);
        $this->audit->log($ok ? 'marcenaria.purchase_order_approved' : 'marcenaria.purchase_order_rejected', $po, ['note' => $note], $m->user_id);

        return $po;
    }

    public function markSent(WorkshopMember $m, int $id): PurchaseOrder
    {
        $po = PurchaseOrder::where('workshop_id', $m->workshop_id)->where('status', 'approved')->findOrFail($id);
        $po->update(['status' => 'sent', 'sent_at' => now()]);

        return $po;
    }

    public function cancelOrder(WorkshopMember $m, int $id): PurchaseOrder
    {
        $po = PurchaseOrder::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if (in_array($po->status, ['partial', 'received', 'cancelled'], true) || PurchaseReceipt::where('purchase_order_id', $po->id)->exists()) {
            $this->fail('invalid', 'Pedido com recebimento não pode ser cancelado.');
        }
        $po->update(['status' => 'cancelled', 'cancelled_at' => now()]);

        return $po;
    }

    public function orderArray(PurchaseOrder $po, bool $full = false): array
    {
        $out = ['id' => $po->id, 'code' => $po->code, 'vendor_id' => $po->vendor_id, 'vendor' => $po->vendor?->name, 'status' => $po->status, 'total_cents' => (int) $po->total_cents,
            'expected_on' => $po->expected_on?->toDateString(), 'installments' => $po->installments, 'first_due_days' => $po->first_due_days, 'notes' => $po->notes, 'warehouse_id' => $po->warehouse_id,
            'origin' => $po->origin, 'created_at' => $po->created_at?->toIso8601String(), 'approved_at' => $po->approved_at?->toIso8601String()];
        if ($full) {
            $out['items'] = $po->items()->get()->map(fn ($i) => ['id' => $i->id, 'item_type' => $i->item_type, 'item_id' => $i->item_id, 'description' => $i->description, 'unit' => $i->unit,
                'quantity' => $i->quantity, 'received_quantity' => $i->received_quantity, 'unit_cost_cents' => (int) $i->unit_cost_cents, 'total_cents' => (int) $i->total_cents])->all();
            $out['receipts'] = PurchaseReceipt::where('purchase_order_id', $po->id)->orderBy('id')->get(['id', 'code', 'total_cents', 'received_at', 'nfe_number'])
                ->map(fn ($r) => ['id' => $r->id, 'code' => $r->code, 'total_cents' => (int) $r->total_cents, 'nfe_number' => $r->nfe_number, 'at' => $r->received_at?->toIso8601String()])->all();
        }

        return $out;
    }

    // ------------------------------------------------------------------ NF-e

    /** Lê o XML e sugere fornecedor e itens (código do fornecedor já ligado antes, ou código de barras). Nada é gravado. */
    public function nfePreview(WorkshopMember $m, string $xml): array
    {
        try {
            $n = NfeParser::parse($xml);
        } catch (EngineError $e) {
            $this->fail($e->key, $e->getMessage());
        }
        $doc = (string) $n['emitter']['document'];
        $vendor = $doc ? Vendor::where('workshop_id', $m->workshop_id)->where('document_hash', self::docHash($doc))->first() : null;
        $warn = [];
        if (PurchaseReceipt::where('workshop_id', $m->workshop_id)->where('nfe_key', $n['key'])->exists()) {
            $warn[] = 'Esta nota já foi recebida.';
        }
        $wdoc = preg_replace('/\D/', '', (string) ($m->workshop->document ?? ''));
        if ($wdoc && $n['recipient']['document'] && $wdoc !== $n['recipient']['document']) {
            $warn[] = 'O destinatário da nota não é o CNPJ/CPF desta marcenaria. Confira.';
        }
        $map = $vendor ? VendorItem::where('vendor_id', $vendor->id)->whereIn('vendor_code', array_column($n['items'], 'code'))->get()->keyBy('vendor_code') : collect();
        $byEan = Product::where('workshop_id', $m->workshop_id)->whereIn('barcode', array_filter(array_column($n['items'], 'ean')))->get()->keyBy('barcode');
        $items = array_map(function ($it) use ($map, $byEan, $m) {
            $hit = $map[$it['code']] ?? null;
            $match = $hit ? ['item_type' => $hit->item_type, 'item_id' => (int) $hit->item_id, 'conversion' => (float) $hit->conversion, 'by' => 'código do fornecedor']
                : (($p = $it['ean'] ? ($byEan[$it['ean']] ?? null) : null) ? ['item_type' => 'product', 'item_id' => $p->id, 'conversion' => 1.0, 'by' => 'código de barras'] : null);
            if ($match) {
                $match['name'] = $this->item($m->workshop_id, $match['item_type'], $match['item_id'])[0];
            }

            return $it + ['match' => $match];
        }, $n['items']);

        return ['nfe' => array_diff_key($n, ['items' => 1]) + ['items' => $items], 'vendor' => $vendor ? $this->vendorArray($vendor) : null,
            'vendor_suggestion' => $vendor ? null : ['name' => $n['emitter']['trade_name'] ?: $n['emitter']['name'], 'document' => $doc], 'warnings' => $warn];
    }

    // ------------------------------------------------------------------ recebimento

    /**
     * $d = [vendor_id, purchase_order_id?, warehouse_id?, items: [[po_item_id?, item_type, item_id, quantity, rejected_quantity?, unit_cost_cents, lot?, create_sheets?, vendor_code?, conversion?]],
     *       nfe?: [key, number, duplicates?], installments?, first_due_on?, freight_cents?, rating_delivery?, rating_quality?, notes?]
     */
    public function receive(WorkshopMember $m, array $d): PurchaseReceipt
    {
        $w = $m->workshop_id;
        $vendor = Vendor::where('workshop_id', $w)->findOrFail((int) $d['vendor_id']);
        $po = ! empty($d['purchase_order_id']) ? PurchaseOrder::where('workshop_id', $w)->findOrFail((int) $d['purchase_order_id']) : null;
        if ($po && (! in_array($po->status, ['approved', 'sent', 'partial'], true) || $po->vendor_id !== $vendor->id)) {
            $this->fail('po_not_receivable', 'Este pedido não está aprovado para receber (ou é de outro fornecedor).');
        }
        $key = $d['nfe']['key'] ?? null;
        if ($key && (! NfeParser::keyValid($key) || PurchaseReceipt::where('workshop_id', $w)->where('nfe_key', $key)->exists())) {
            $this->fail('nfe_duplicate', 'Chave da NF-e inválida ou nota já recebida.', 409);
        }

        return DB::transaction(function () use ($m, $w, $d, $vendor, $po, $key) {
            $r = PurchaseReceipt::create(['workshop_id' => $w, 'code' => $this->nextCode($w, 'RC', PurchaseReceipt::class), 'purchase_order_id' => $po?->id, 'vendor_id' => $vendor->id,
                'warehouse_id' => $d['warehouse_id'] ?? $po?->warehouse_id, 'nfe_key' => $key, 'nfe_number' => $d['nfe']['number'] ?? null, 'total_cents' => 0,
                'rating_delivery' => $d['rating_delivery'] ?? null, 'rating_quality' => $d['rating_quality'] ?? null, 'notes' => $d['notes'] ?? null, 'received_by' => $m->user_id, 'received_at' => now()]);
            $total = 0;
            foreach ($d['items'] as $it) {
                [$name, , $integer] = $this->item($w, $it['item_type'], (int) $it['item_id']);
                $conv = (float) ($it['conversion'] ?? 1) ?: 1.0;           // unidade da nota → unidade do estoque (ex.: caixa com 10)
                $qty = round((float) $it['quantity'] * $conv, 3);
                $rej = round((float) ($it['rejected_quantity'] ?? 0) * $conv, 3);
                $acc = round($qty - $rej, 3);
                $unit = (int) round((int) $it['unit_cost_cents'] / $conv);
                if ($qty <= 0 || $acc < 0) {
                    $this->fail('invalid_quantity', "{$name}: quantidade recusada maior que a recebida.");
                }
                $poItem = null;
                if (! empty($it['po_item_id'])) {
                    $poItem = PurchaseOrderItem::where('purchase_order_id', $po?->id)->lockForUpdate()->findOrFail((int) $it['po_item_id']);
                    $poItem->update(['received_quantity' => round($poItem->received_quantity + $acc, 3)]);
                }
                PurchaseReceiptItem::create(['receipt_id' => $r->id, 'po_item_id' => $poItem?->id, 'item_type' => $it['item_type'], 'item_id' => (int) $it['item_id'], 'description' => mb_substr($name, 0, 200),
                    'quantity' => $qty, 'rejected_quantity' => $rej, 'unit_cost_cents' => $unit, 'lot' => $it['lot'] ?? null, 'note' => $it['note'] ?? null]);
                if ($acc > 0) {
                    $inv = Inventory::where('workshop_id', $w)->where('item_type', $it['item_type'])->where('item_id', (int) $it['item_id'])->first();
                    $avg = SheetCosting::weightedAverage((float) ($inv->quantity ?? 0), $inv?->avg_cost_cents !== null ? (int) $inv->avg_cost_cents : null, $acc, $unit);
                    $inv = $this->ops->move($w, $it['item_type'], (int) $it['item_id'], 'in', $acc, "Recebimento {$r->code}", $m->user_id, 'purchase_receipt', $r->id);
                    $inv->update(['avg_cost_cents' => $avg]);
                    if ($it['item_type'] === 'product') {
                        Product::whereKey((int) $it['item_id'])->update(['avg_cost_cents' => $avg, 'cost_cents' => $unit]);
                    }
                    if ($it['item_type'] === 'material' && ! empty($it['create_sheets']) && $integer) {
                        $this->stock->createSheets($w, ['material_id' => (int) $it['item_id'], 'quantity' => (int) floor($acc), 'cost_cents' => $unit, 'lot' => $it['lot'] ?? null,
                            'warehouse_id' => $r->warehouse_id], $m->user_id, $r->id);
                    }
                    VendorPrice::create(['workshop_id' => $w, 'vendor_id' => $vendor->id, 'item_type' => $it['item_type'], 'item_id' => (int) $it['item_id'], 'unit_cost_cents' => $unit,
                        'source' => 'receipt', 'source_id' => $r->id, 'recorded_at' => now()]);
                }
                if (! empty($it['vendor_code'])) { // aprende o código do fornecedor para a próxima nota
                    VendorItem::updateOrCreate(['vendor_id' => $vendor->id, 'vendor_code' => mb_substr($it['vendor_code'], 0, 60)], ['item_type' => $it['item_type'], 'item_id' => (int) $it['item_id'], 'conversion' => $conv]);
                }
                $total += (int) round($acc * $unit);
            }
            $total += (int) ($d['freight_cents'] ?? 0);
            $r->update(['total_cents' => $total]);
            $this->payables($m, $r, $vendor, $total, $d, $po);
            if ($po) {
                $items = PurchaseOrderItem::where('purchase_order_id', $po->id)->get();
                $st = PurchaseNeeds::receiptStatus($items->pluck('quantity')->all(), $items->pluck('received_quantity')->all());
                $po->update(['status' => $st === 'received' ? 'received' : 'partial']);
            }
            if (! empty($d['rating_delivery']) || ! empty($d['rating_quality'])) {
                $vendor->increment('rating_sum', (int) ($d['rating_delivery'] ?? $d['rating_quality']) + (int) ($d['rating_quality'] ?? $d['rating_delivery']));
                $vendor->increment('rating_count');
            }
            $this->audit->log('marcenaria.purchase_received', $r, ['total_cents' => $total, 'nfe' => $key], $m->user_id);

            return $r;
        });
    }

    /** Contas a pagar: duplicatas da NF-e quando somam o total; senão parcelas mensais do pedido/recebimento. */
    private function payables(WorkshopMember $m, PurchaseReceipt $r, Vendor $vendor, int $total, array $d, ?PurchaseOrder $po): void
    {
        if ($total <= 0) {
            return;
        }
        $dups = $d['nfe']['duplicates'] ?? [];
        if ($dups && array_sum(array_column($dups, 'cents')) === $total) {
            foreach ($dups as $i => $x) {
                FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'compra', 'description' => "{$r->code} — NF {$r->nfe_number} dup. ".($x['number'] ?? $i + 1),
                    'amount_cents' => (int) $x['cents'], 'due_on' => $x['due_on'] ?? today()->toDateString(), 'status' => 'open', 'counterparty' => $vendor->name, 'installment_number' => $i + 1, 'created_by_user_id' => $m->user_id]);
            }

            return;
        }
        $n = max(1, (int) ($d['installments'] ?? $po?->installments ?? 1));
        $first = $d['first_due_on'] ?? today()->addDays((int) ($po?->first_due_days ?? 30))->toDateString();
        foreach (Installments::monthly($total, $n, $first) as $p) {
            FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'payable', 'category' => 'compra', 'description' => "{$r->code} — {$vendor->name} {$p['number']}/{$n}",
                'amount_cents' => $p['amount_cents'], 'due_on' => $p['due_on'], 'status' => 'open', 'counterparty' => $vendor->name, 'installment_number' => $p['number'], 'created_by_user_id' => $m->user_id]);
        }
    }

    /** Devolução ao fornecedor: sai do estoque (chapas do recebimento viram descartadas) e vira crédito a receber. */
    public function returnToVendor(WorkshopMember $m, int $receiptId, array $items, string $reason): PurchaseReturn
    {
        return DB::transaction(function () use ($m, $receiptId, $items, $reason) {
            $r = PurchaseReceipt::where('workshop_id', $m->workshop_id)->lockForUpdate()->findOrFail($receiptId);
            $amount = 0;
            $rows = [];
            foreach ($items as $x) {
                $it = PurchaseReceiptItem::where('receipt_id', $r->id)->findOrFail((int) $x['receipt_item_id']);
                $q = round((float) $x['quantity'], 3);
                $left = round($it->quantity - $it->rejected_quantity - $it->returned_quantity, 3);
                if ($q <= 0 || $q > $left) {
                    $this->fail('invalid_quantity', "{$it->description}: dá para devolver até {$left}.");
                }
                $it->update(['returned_quantity' => round($it->returned_quantity + $q, 3)]);
                $this->ops->move($m->workshop_id, $it->item_type, (int) $it->item_id, 'out', $q, "Devolução ao fornecedor ({$r->code})", $m->user_id, 'purchase_return', $r->id);
                if ($it->item_type === 'material') {
                    foreach (Sheet::where('receipt_id', $r->id)->where('material_id', $it->item_id)->where('status', 'available')->orderByDesc('id')->limit((int) $q)->get() as $s) {
                        $s->update(['status' => 'discarded', 'notes' => 'Devolvida ao fornecedor']);
                        SheetEvent::create(['sheet_id' => $s->id, 'kind' => 'returned', 'from_status' => 'available', 'to_status' => 'discarded', 'note' => mb_substr($reason, 0, 300), 'user_id' => $m->user_id, 'created_at' => now()]);
                    }
                }
                $value = (int) round($q * $it->unit_cost_cents);
                $amount += $value;
                $rows[] = ['receipt_item_id' => $it->id, 'description' => $it->description, 'quantity' => $q, 'amount_cents' => $value];
            }
            $ret = PurchaseReturn::create(['workshop_id' => $m->workshop_id, 'receipt_id' => $r->id, 'amount_cents' => $amount, 'reason' => mb_substr($reason, 0, 300), 'items' => $rows, 'user_id' => $m->user_id, 'created_at' => now()]);
            FinancialTransaction::create(['workshop_id' => $m->workshop_id, 'kind' => 'receivable', 'category' => 'devolucao_fornecedor', 'description' => "Devolução {$r->code}",
                'amount_cents' => $amount, 'due_on' => today()->addDays(30), 'status' => 'open', 'counterparty' => Vendor::whereKey($r->vendor_id)->value('name'), 'created_by_user_id' => $m->user_id]);
            $this->audit->log('marcenaria.purchase_returned', $r, ['amount_cents' => $amount], $m->user_id);

            return $ret;
        });
    }

    // ------------------------------------------------------------------ sugestão de compra

    /** Itens abaixo do mínimo ou comprometidos (saldo negativo), descontando o que já está pedido. Agrupado pelo último fornecedor. */
    public function suggestions(int $workshopId): array
    {
        $pending = PurchaseOrderItem::query()->join('mc_purchase_orders as po', 'po.id', '=', 'mc_purchase_order_items.purchase_order_id')
            ->where('po.workshop_id', $workshopId)->whereIn('po.status', ['pending_approval', 'approved', 'sent', 'partial'])
            ->selectRaw("mc_purchase_order_items.item_type || ':' || mc_purchase_order_items.item_id as k, sum(mc_purchase_order_items.quantity - mc_purchase_order_items.received_quantity) as q")
            ->groupBy('mc_purchase_order_items.item_type', 'mc_purchase_order_items.item_id')->pluck('q', 'k');
        $out = [];
        foreach (Inventory::where('workshop_id', $workshopId)->get() as $inv) {
            $max = $inv->item_type === 'product' ? Product::whereKey($inv->item_id)->value('max_stock') : null;
            $integer = in_array($inv->unit, ['un', 'chapa', 'kit', 'peca'], true);
            $q = PurchaseNeeds::suggest((float) $inv->quantity, $inv->min_quantity, $max !== null ? (float) $max : null, (float) ($pending[$inv->item_type.':'.$inv->item_id] ?? 0), $integer);
            if ($q <= 0) {
                continue;
            }
            $last = VendorPrice::where('workshop_id', $workshopId)->where('item_type', $inv->item_type)->where('item_id', $inv->item_id)->orderByDesc('recorded_at')->first();
            [$name, $unit] = $this->item($workshopId, $inv->item_type, (int) $inv->item_id);
            $out[] = ['item_type' => $inv->item_type, 'item_id' => (int) $inv->item_id, 'name' => $name, 'unit' => $unit, 'quantity' => (float) $inv->quantity, 'min' => $inv->min_quantity,
                'pending' => (float) ($pending[$inv->item_type.':'.$inv->item_id] ?? 0), 'suggested' => $q, 'vendor_id' => $last?->vendor_id, 'last_cost_cents' => $last ? (int) $last->unit_cost_cents : null,
                'reason' => (float) $inv->quantity < 0 ? 'comprometido por projeto' : 'abaixo do mínimo'];
        }
        $names = Vendor::whereIn('id', array_filter(array_column($out, 'vendor_id')))->pluck('name', 'id');

        return array_map(fn ($x) => $x + ['vendor' => $x['vendor_id'] ? ($names[$x['vendor_id']] ?? null) : null], $out);
    }

    /** Cria um rascunho de pedido por fornecedor com os itens escolhidos (agrupa necessidades de vários projetos). */
    public function ordersFromSuggestions(WorkshopMember $m, array $rows, string $origin = 'suggestion'): array
    {
        $ids = [];
        foreach (collect($rows)->groupBy('vendor_id') as $vid => $items) {
            $ids[] = $this->saveOrder($m, ['vendor_id' => (int) $vid, 'origin' => ['type' => $origin], 'items' => $items->map(fn ($r) => ['item_type' => $r['item_type'], 'item_id' => (int) $r['item_id'],
                'quantity' => (float) $r['quantity'], 'unit_cost_cents' => (int) ($r['unit_cost_cents'] ?? 0)])->all()], null)->id;
        }

        return $ids;
    }
}
