<?php

namespace App\Http\Controllers\Api\V1\Marceneiro;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Marcenaria\Engine\EngineError;
use App\Domains\Marcenaria\Engine\XlsxReader;
use App\Domains\Marcenaria\Erp\CashService;
use App\Domains\Marcenaria\Erp\CreditService;
use App\Domains\Marcenaria\Erp\PosCatalogService;
use App\Domains\Marcenaria\Erp\PosChargeService;
use App\Domains\Marcenaria\Erp\PosService;
use App\Domains\Marcenaria\Models\CashSession;
use App\Domains\Marcenaria\Models\Customer;
use App\Domains\Marcenaria\Models\PosCharge;
use App\Domains\Marcenaria\Models\PosSale;
use App\Domains\Marcenaria\Models\PriceTable;
use App\Domains\Marcenaria\Models\Product;
use App\Domains\Marcenaria\Models\WorkshopMember;
use App\Domains\Marcenaria\Payments\MercadoPagoMarketplace;
use App\Domains\Marcenaria\Services\WorkshopAccess;
use App\Domains\Marcenaria\Support\McCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** PDV, produtos, tabelas de preço e caixa (ADR-074). Toda rota passa por WorkshopAccess (marcenaria + permissão + módulo). */
class MarceneiroPosController extends Controller
{
    public function __construct(private readonly WorkshopAccess $access, private readonly PosCatalogService $catalog, private readonly PosService $pos,
        private readonly CashService $cash, private readonly AuditLogger $audit, private readonly PosChargeService $charges,
        private readonly CreditService $credits) {}

    private function member(Request $r, int $w, ?string $perm, string $module = 'pos'): WorkshopMember
    {
        $m = $this->access->member($r->user(), $w, $perm);
        $this->access->requireModule($m->workshop, $module);

        return $m;
    }

    /** Uma de várias permissões. */
    private function any(WorkshopMember $m, array $perms): void
    {
        foreach ($perms as $p) {
            if ($m->can($p)) {
                return;
            }
        }
        throw new TrackingException('forbidden', 'Seu acesso não permite esta ação.', 403);
    }

    // ------------------------------------------------------------------ catálogo do PDV

    /** GET pdv/catalogo — tudo o que o PDV guarda no aparelho para vender sem internet. */
    public function snapshot(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $this->cash->ensureDefaultRegister($m->workshop_id);
        $members = WorkshopMember::where('workshop_id', $m->workshop_id)->where('status', 'active')->with('user:id,name')->get()
            ->filter(fn ($x) => $x->can('pos.sell'))->map(fn ($x) => ['user_id' => $x->user_id, 'name' => $x->user?->name])->values();

        $snap = $this->catalog->snapshot($m->workshop, false);
        $mp = $this->charges->availability($m->workshop_id);
        if (! $mp['enabled']) { // Pix/Point do Mercado Pago só aparecem com a integração ligada e a conta conectada
            unset($snap['methods']['pix_mp'], $snap['methods']['point']);
        }

        return response()->json(['data' => $snap + ['mp' => $mp, 'registers' => $this->cash->registers($m->workshop_id), 'sellers' => $members,
            'me' => ['user_id' => $m->user_id, 'permissions' => $m->permissions()]]]);
    }

    public function lookup(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $d = $r->validate(['code' => ['required', 'string', 'max:60'], 'price_table_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->catalog->lookup($m->workshop, $d['code'], $d['price_table_id'] ?? null)]);
    }

    public function quickCustomer(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:160']]);
        $d['phone'] = isset($d['phone']) ? (preg_replace('/\D/', '', $d['phone']) ?: null) : null;
        $c = Customer::create($d + ['workshop_id' => $m->workshop_id, 'source' => 'pdv']);
        $this->audit->log('marcenaria.pos_customer_created', $c, [], $r->user()->id);

        return response()->json(['data' => ['id' => $c->id, 'name' => $c->name]], 201);
    }

    public function customers(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }
        $digits = preg_replace('/\D/', '', $q);
        // telefone é criptografado: busca por nome no banco; por telefone, compara depois de decifrar (lista limitada)
        $list = Customer::where('workshop_id', $m->workshop_id)->whereLikeText('name', '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%')->orderBy('name')->limit(20)->get();
        if (strlen($digits) >= 8 && $list->isEmpty()) {
            $list = Customer::where('workshop_id', $m->workshop_id)->orderByDesc('id')->limit(2000)->get()->filter(fn ($c) => $c->phone && str_contains((string) $c->phone, $digits))->take(20);
        }

        return response()->json(['data' => $list->map(fn ($c) => ['id' => $c->id, 'name' => $c->name, 'phone_end' => $c->phone ? substr((string) $c->phone, -4) : null])->values()]);
    }

    // ------------------------------------------------------------------ vendas

    private function saleRules(): array
    {
        return ['client_uuid' => ['required', 'uuid'], 'register_id' => ['required', 'integer'], 'customer_id' => ['nullable', 'integer'], 'seller_user_id' => ['nullable', 'integer'],
            'price_table_id' => ['nullable', 'integer'], 'items' => ['required', 'array', 'min:1', 'max:300'], 'items.*.kind' => ['required', 'in:product,cut_piece,offcut,custom'],
            'items.*.product_id' => ['nullable', 'integer'], 'items.*.offcut_id' => ['nullable', 'integer'], 'items.*.quantity' => ['nullable', 'numeric', 'min:0.001', 'max:1000000'],
            'items.*.unit_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'], 'items.*.discount_cents' => ['nullable', 'integer', 'min:0'],
            'items.*.description' => ['nullable', 'string', 'max:200'], 'items.*.unit' => ['nullable', 'string', 'max:8'], 'items.*.cut' => ['nullable', 'array'],
            'items.*.cut.length_mm' => ['nullable', 'integer', 'min:1', 'max:10000'], 'items.*.cut.width_mm' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'items.*.cut.quantity' => ['nullable', 'integer', 'min:1', 'max:10000'], 'items.*.cut.edges_long' => ['nullable', 'integer', 'min:0', 'max:2'],
            'items.*.cut.edges_short' => ['nullable', 'integer', 'min:0', 'max:2'], 'items.*.cut.policy' => ['nullable', 'in:proportional,full_sheet'],
            'discount_cents' => ['nullable', 'integer', 'min:0'], 'surcharge_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'], 'notes' => ['nullable', 'string', 'max:500'],
            'payments' => ['nullable', 'array', 'max:10'], 'payments.*.method' => ['required', Rule::in(array_keys(McCatalog::PAYMENT_METHODS))],
            'payments.*.amount_cents' => ['required', 'integer', 'min:1', 'max:10000000000'], 'payments.*.installments' => ['nullable', 'integer', 'min:1', 'max:48'],
            'payments.*.auth_code' => ['nullable', 'string', 'max:40'], 'payments.*.charge_id' => ['nullable', 'integer'], 'payments.*.voucher_code' => ['nullable', 'string', 'max:16'], 'payments.*.first_due_on' => ['nullable', 'date', 'after_or_equal:today'],
            'offline_created_at' => ['nullable', 'date', 'before_or_equal:now', 'after:-30 days']];
    }

    /** POST pdv/vendas — fecha a venda (idempotente por client_uuid). */
    public function complete(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $sale = $this->pos->save($m, $r->validate($this->saleRules()), 'complete');

        return response()->json(['data' => $this->pos->receipt($sale)], $sale->wasRecentlyCreated ? 201 : 200);
    }

    /** POST pdv/vendas/suspender — guarda para retomar depois. */
    public function suspend(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $sale = $this->pos->save($m, $r->validate($this->saleRules()), 'suspend');

        return response()->json(['data' => $this->pos->saleArray($sale, true)], 201);
    }

    /** POST pdv/sincronizar — fila de vendas feitas sem internet; cada uma volta com resultado próprio. */
    public function sync(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $batch = $r->validate(['sales' => ['required', 'array', 'min:1', 'max:50']])['sales'];
        $out = [];
        foreach ($batch as $i => $raw) {
            try {
                $d = validator($raw, array_merge($this->saleRules(), ['offline_created_at' => ['required', 'date', 'before_or_equal:now', 'after:-30 days']]))->validate();
                $sale = $this->pos->save($m, $d, 'complete');
                $out[] = ['client_uuid' => $raw['client_uuid'] ?? null, 'ok' => true, 'code' => $sale->code, 'id' => $sale->id, 'warnings' => $sale->sync_warnings ?? []];
            } catch (TrackingException $e) {
                $out[] = ['client_uuid' => $raw['client_uuid'] ?? null, 'ok' => false, 'error' => $e->getMessage(), 'retry' => in_array($e->errorCode ?? '', ['no_open_session'], true)];
            } catch (ModelNotFoundException) {
                $out[] = ['client_uuid' => $raw['client_uuid'] ?? null, 'ok' => false, 'error' => 'Produto, cliente, caixa ou sobra da venda não existe mais.', 'retry' => false];
            } catch (ValidationException $e) {
                $out[] = ['client_uuid' => $raw['client_uuid'] ?? null, 'ok' => false, 'error' => collect($e->errors())->flatten()->first(), 'retry' => false];
            }
        }

        return response()->json(['data' => $out]);
    }

    public function sales(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $d = $r->validate(['status' => ['nullable', 'in:completed,suspended,cancelled'], 'from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'q' => ['nullable', 'string', 'max:30'],
            'session_id' => ['nullable', 'integer'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = PosSale::where('workshop_id', $m->workshop_id)->with('customer:id,name')
            ->when($d['status'] ?? null, fn ($q, $s) => $q->where('status', $s), fn ($q) => $q->whereIn('status', ['completed', 'suspended', 'cancelled']))
            ->when($d['from'] ?? null, fn ($q, $f) => $q->where('created_at', '>=', $f.' 00:00:00'))->when($d['to'] ?? null, fn ($q, $t) => $q->where('created_at', '<=', $t.' 23:59:59'))
            ->when($d['q'] ?? null, fn ($q, $c) => $q->where('code', 'like', '%'.strtoupper($c).'%'))->when($d['session_id'] ?? null, fn ($q, $s) => $q->where('session_id', $s))
            // quem só vende vê as próprias vendas; gestão (cancelar ou fechar caixa) vê todas
            ->when(! $m->can('pos.cancel') && ! $m->can('cash.close'), fn ($q) => $q->where('operator_user_id', $m->user_id))
            ->orderByDesc('id');
        $page = $q->paginate(50, ['*'], 'page', $d['page'] ?? 1);

        return response()->json(['data' => collect($page->items())->map(fn ($s) => $this->pos->saleArray($s)), 'meta' => ['total' => $page->total(), 'last_page' => $page->lastPage()]]);
    }

    public function sale(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $s = PosSale::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if ($s->operator_user_id !== $m->user_id && ! $m->can('pos.cancel') && ! $m->can('cash.close')) {
            throw new TrackingException('not_found', 'Venda não encontrada.', 404);
        }

        return response()->json(['data' => $this->pos->receipt($s)]);
    }

    public function cancel(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.cancel');
        $d = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300'], 'session_id' => ['nullable', 'integer']]);

        return response()->json(['data' => $this->pos->saleArray($this->pos->cancel($m, $id, $d['reason'], $d['session_id'] ?? null), true)]);
    }

    public function discard(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $this->pos->discard($m, $id);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function cuts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $this->any($m, ['pos.sell', 'production.view']);

        return response()->json(['data' => $this->pos->cutQueue($m->workshop_id, $r->boolean('done'))]);
    }

    public function cutDone(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $this->any($m, ['pos.sell', 'production.manage']);
        $this->pos->cutDone($m, $id);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ produtos e tabelas de preço

    public function products(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $this->any($m, ['products.manage', 'pos.sell']);
        $d = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'category' => ['nullable', 'string', 'max:60']]);

        return response()->json(['data' => $this->catalog->products($m->workshop_id, $m->can('costs.view'), $d + ['limit' => 2000]),
            'meta' => ['units' => McCatalog::SALE_UNITS, 'kinds' => McCatalog::PRODUCT_KINDS, 'table_kinds' => McCatalog::PRICE_TABLE_KINDS, 'tables' => $this->catalog->tables($m->workshop_id),
                'can_price' => $m->can('prices.edit'), 'can_cost' => $m->can('costs.view'), 'categories' => Product::where('workshop_id', $m->workshop_id)->whereNotNull('category')->distinct()->orderBy('category')->pluck('category')]]);
    }

    public function saveProduct(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'products.manage');
        $d = $r->validate(['sku' => ['required', 'string', 'max:60'], 'barcode' => ['nullable', 'string', 'max:20'], 'plu' => ['nullable', 'string', 'regex:/^\d{4,6}$/'],
            'kind' => ['required', Rule::in(array_keys(McCatalog::PRODUCT_KINDS))], 'name' => ['required', 'string', 'min:2', 'max:160'], 'description' => ['nullable', 'string', 'max:3000'],
            'category' => ['nullable', 'string', 'max:60'], 'subcategory' => ['nullable', 'string', 'max:60'], 'brand' => ['nullable', 'string', 'max:60'], 'manufacturer' => ['nullable', 'string', 'max:80'],
            'vendor_name' => ['nullable', 'string', 'max:120'], 'unit' => ['required', Rule::in(array_keys(McCatalog::SALE_UNITS))], 'material_id' => ['nullable', 'integer'], 'hardware_id' => ['nullable', 'integer'],
            'length_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'width_mm' => ['nullable', 'integer', 'min:1', 'max:100000'], 'thickness_mm' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'weight_g' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'color' => ['nullable', 'string', 'max:60'], 'texture' => ['nullable', 'string', 'max:60'],
            'cost_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'], 'avg_cost_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'price_cents' => ['required', 'integer', 'min:0', 'max:10000000000'], 'price_m2_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000'],
            'min_stock' => ['nullable', 'numeric', 'min:0'], 'max_stock' => ['nullable', 'numeric', 'min:0'], 'location' => ['nullable', 'string', 'max:60'],
            'fiscal' => ['nullable', 'array'], 'fiscal.ncm' => ['nullable', 'string', 'regex:/^\d{8}$/'], 'fiscal.cest' => ['nullable', 'string', 'regex:/^\d{7}$/'], 'fiscal.origin' => ['nullable', 'integer', 'min:0', 'max:8'],
            'fiscal.cfop' => ['nullable', 'string', 'regex:/^\d{4}$/'], 'fiscal.notes' => ['nullable', 'string', 'max:300'],
            'track_stock' => ['nullable', 'boolean'], 'weighable' => ['nullable', 'boolean'], 'pos_visible' => ['nullable', 'boolean'], 'active' => ['nullable', 'boolean']]);
        if (! $id && ! $m->can('prices.edit') && ($d['price_cents'] ?? 0) > 0) {
            // cadastrar produto novo com preço é definir preço: precisa de "alterar preços"
            throw new TrackingException('price_locked', 'Seu acesso não permite definir preços. Cadastre com preço zero e peça para a gestão.', 403);
        }
        $p = DB::transaction(fn () => $this->catalog->saveProduct($m->workshop_id, $d, $id, $m->can('prices.edit'), $m->can('costs.view')));
        $this->audit->log('marcenaria.product_saved', $p, ['sku' => $p->sku, 'price_cents' => $p->price_cents], $r->user()->id);

        return response()->json(['data' => $this->catalog->productArray($p, $m->can('costs.view'))], $id ? 200 : 201);
    }

    public function importProducts(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'products.manage');
        $r->validate(['file' => ['required', 'file', 'max:4096', 'mimetypes:text/plain,text/csv,application/csv,application/vnd.ms-excel,application/zip,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']]);
        $f = $r->file('file');
        if (strtolower($f->getClientOriginalExtension()) === 'xlsx' || str_contains((string) $f->getMimeType(), 'spreadsheetml') || $f->getMimeType() === 'application/zip') {
            try { // planilha Excel → mesmo importador do CSV (ADR-085)
                $csv = XlsxReader::toCsv(XlsxReader::rows($f->getRealPath()));
            } catch (EngineError $e) {
                throw new TrackingException($e->key, $e->getMessage(), 422);
            }
        } else {
            $csv = (string) file_get_contents($f->getRealPath());
        }
        $res = $this->catalog->importCsv($m->workshop_id, $csv, $m->can('prices.edit'), $m->can('costs.view'));
        $this->audit->log('marcenaria.products_imported', $m->workshop, ['imported' => $res['imported'], 'errors' => $res['error_count']], $r->user()->id);

        return response()->json(['data' => $res]);
    }

    public function saveTable(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'products.manage');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'kind' => ['required', Rule::in(array_keys(McCatalog::PRICE_TABLE_KINDS))], 'is_default' => ['nullable', 'boolean'],
            'active' => ['nullable', 'boolean'], 'valid_from' => ['nullable', 'date'], 'valid_until' => ['nullable', 'date', 'after_or_equal:valid_from']]);
        if (PriceTable::where('workshop_id', $m->workshop_id)->where('name', $d['name'])->when($id, fn ($q) => $q->whereKeyNot($id))->exists()) {
            throw new TrackingException('name_taken', 'Já existe uma tabela com este nome.', 422);
        }
        $t = DB::transaction(function () use ($m, $d, $id) {
            $t = $id ? PriceTable::where('workshop_id', $m->workshop_id)->findOrFail($id) : new PriceTable(['workshop_id' => $m->workshop_id]);
            $t->fill($d)->save();
            if (! empty($d['is_default'])) {
                PriceTable::where('workshop_id', $m->workshop_id)->whereKeyNot($t->id)->update(['is_default' => false]);
            }

            return $t;
        });
        $this->audit->log('marcenaria.price_table_saved', $t, [], $r->user()->id);

        return response()->json(['data' => ['id' => $t->id]], $id ? 200 : 201);
    }

    public function tablePrices(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'prices.edit');
        $d = $r->validate(['prices' => ['required', 'array', 'max:5000'], 'prices.*.product_id' => ['required', 'integer'], 'prices.*.price_cents' => ['present', 'nullable', 'integer', 'min:0', 'max:10000000000']]);
        $n = $this->catalog->setTablePrices($m->workshop_id, $id, $d['prices']);
        $this->audit->log('marcenaria.price_table_prices', PriceTable::find($id), ['count' => $n], $r->user()->id);

        return response()->json(['data' => ['updated' => $n]]);
    }

    public function settings(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'workshop.edit');
        $d = $r->validate(['discount_limit_bp' => ['nullable', 'integer', 'min:0', 'max:10000'], 'cut_price_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'edge_price_m_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'], 'edge_waste_pct' => ['nullable', 'integer', 'min:0', 'max:100'], 'cut_policy' => ['nullable', 'in:proportional,full_sheet'],
            'scale_plu_digits' => ['nullable', 'integer', 'min:4', 'max:6'], 'scale_mode' => ['nullable', 'in:weight,price'], 'receipt_width' => ['nullable', 'in:58,80'],
            'receipt_header' => ['nullable', 'string', 'max:300'], 'receipt_footer' => ['nullable', 'string', 'max:300'], 'allow_negative_stock' => ['nullable', 'boolean'],
            'purchase_auto_approve_cents' => ['nullable', 'integer', 'min:0', 'max:10000000000']]);
        if (array_key_exists('purchase_auto_approve_cents', $d) && ! $m->can('purchasing.approve')) {
            throw new TrackingException('forbidden', 'Só quem aprova compras define o limite de aprovação automática.', 403);
        }
        $cur = $m->workshop->pos_settings ?? [];
        foreach (['cut_price_cents', 'edge_price_m_cents', 'discount_limit_bp'] as $k) { // valores comerciais: precisam de "alterar preços"
            if (array_key_exists($k, $d) && ($d[$k] ?? null) !== ($cur[$k] ?? null) && ! $m->can('prices.edit')) {
                throw new TrackingException('price_locked', 'Seu acesso não permite alterar preços e limites de desconto.', 403);
            }
        }
        $m->workshop->update(['pos_settings' => array_merge($cur, $d)]);
        $this->audit->log('marcenaria.pos_settings', $m->workshop, $d, $r->user()->id);

        return response()->json(['data' => PosCatalogService::settings($m->workshop->refresh())]);
    }

    // ------------------------------------------------------------------ caixa

    public function registers(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $this->any($m, ['pos.sell', 'cash.operate', 'cash.close']);
        $this->cash->ensureDefaultRegister($m->workshop_id);

        return response()->json(['data' => $this->cash->registers($m->workshop_id)]);
    }

    public function saveRegister(Request $r, int $workshop, ?int $id = null): JsonResponse
    {
        $m = $this->member($r, $workshop, 'branches.manage', 'cash');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'code' => ['required', 'string', 'max:10', 'regex:/^[A-Z0-9-]+$/'], 'branch_id' => ['nullable', 'integer'],
            'warehouse_id' => ['nullable', 'integer'], 'active' => ['nullable', 'boolean'], 'mp_terminal_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9_\-]+$/']]);
        $reg = $this->cash->saveRegister($m->workshop_id, $d, $id, fn ($mod) => $this->access->requireModule($m->workshop, $mod));
        $this->audit->log('marcenaria.cash_register_saved', $reg, ['code' => $reg->code], $r->user()->id);

        return response()->json(['data' => ['id' => $reg->id]], $id ? 200 : 201);
    }

    public function openRegister(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'cash.operate', 'cash');
        $d = $r->validate(['opening_cents' => ['required', 'integer', 'min:0', 'max:100000000']]);
        $s = $this->cash->open($m->workshop_id, $id, $d['opening_cents'], $r->user()->id);

        return response()->json(['data' => $this->cash->sessionArray($s, true)], 201);
    }

    public function session(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $s = CashSession::where('workshop_id', $m->workshop_id)->with('register')->findOrFail($id);
        if (! ($s->opened_by === $m->user_id && $m->can('cash.operate')) && ! $m->can('cash.close') && ! $m->can('finance.view')) {
            throw new TrackingException('forbidden', 'Seu acesso não permite ver este caixa.', 403);
        }

        return response()->json(['data' => $this->cash->sessionArray($s, true)]);
    }

    public function movement(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $d = $r->validate(['kind' => ['required', 'in:supply,withdrawal,transfer'], 'amount_cents' => ['required', 'integer', 'min:1', 'max:100000000'],
            'note' => ['nullable', 'string', 'max:300'], 'to_session_id' => ['nullable', 'integer']]);
        $this->any($m, [$d['kind'] === 'supply' ? 'cash.operate' : 'cash.withdraw']);

        return response()->json(['data' => $this->cash->movement($m->workshop_id, $id, $d['kind'], $d['amount_cents'], $d['note'] ?? null, $r->user()->id, $d['to_session_id'] ?? null)], 201);
    }

    /** Fechamento: quem tem "fechar caixa" fecha qualquer um; o operador fecha o turno que ele mesmo abriu. */
    public function closeSession(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $s = CashSession::where('workshop_id', $m->workshop_id)->findOrFail($id);
        if (! $m->can('cash.close') && ! ($m->can('cash.operate') && $s->opened_by === $m->user_id)) {
            throw new TrackingException('forbidden', 'Seu acesso não permite fechar este caixa.', 403);
        }
        $d = $r->validate(['counts' => ['present', 'array'], 'counts.*' => ['integer', 'min:0', 'max:100000'], 'justification' => ['nullable', 'string', 'max:500']]);
        $s = $this->cash->close($m->workshop_id, $id, $d['counts'], $d['justification'] ?? null, $r->user()->id);

        return response()->json(['data' => $this->cash->sessionArray($s->load('register'), true)]);
    }

    public function sessions(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $this->any($m, ['cash.close', 'finance.view']);
        $d = $r->validate(['from' => ['nullable', 'date'], 'to' => ['nullable', 'date'], 'register_id' => ['nullable', 'integer']]);
        $from = $d['from'] ?? now()->subDays(30)->toDateString();
        $to = $d['to'] ?? now()->toDateString();
        $list = CashSession::where('workshop_id', $m->workshop_id)->with('register')->whereBetween('opened_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->when($d['register_id'] ?? null, fn ($q, $x) => $q->where('register_id', $x))->orderByDesc('opened_at')->limit(300)->get();

        return response()->json(['data' => $list->map(fn ($s) => $this->cash->sessionArray($s, false)), 'report' => $this->cash->report($m->workshop_id, $from, $to)]);
    }

    // ------------------------------------------------------------------ Mercado Pago no PDV (ADR-075)

    public function createCharge(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $d = $r->validate(['sale_client_uuid' => ['required', 'uuid'], 'register_id' => ['required', 'integer'], 'method' => ['required', 'in:pix_mp,point'],
            'amount_cents' => ['required', 'integer', 'min:1', 'max:10000000000'], 'payer_email' => ['nullable', 'email', 'max:160'],
            'card_type' => ['nullable', 'in:debit_card,credit_card,voucher_card,qr'], 'print_on_terminal' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->charges->toArray($this->charges->create($m, $d))], 201);
    }

    public function charge(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');

        return response()->json(['data' => $this->charges->toArray($r->boolean('check') ? $this->charges->refresh($m, $id)
            : PosCharge::where('workshop_id', $m->workshop_id)->findOrFail($id))]);
    }

    public function cancelCharge(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');

        return response()->json(['data' => $this->charges->toArray($this->charges->cancel($m, $id))]);
    }

    /** Cobranças pagas que não entraram em venda (ex.: aparelho desligou): para estornar ou conferir. */
    public function orphanCharges(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, null, 'cash');
        $this->any($m, ['cash.close', 'refunds.manage']);
        $list = PosCharge::where('workshop_id', $m->workshop_id)->whereNull('sale_id')->whereIn('status', ['approved', 'needs_check'])
            ->where('created_at', '<', now()->subMinutes(10))->orderByDesc('id')->limit(100)->get();

        return response()->json(['data' => $list->map(fn ($c) => $this->charges->toArray($c))]);
    }

    public function terminals(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'branches.manage');
        $a = $this->charges->account($m->workshop_id) ?? throw new TrackingException('mp_not_connected', 'Conecte a conta Mercado Pago da marcenaria primeiro.', 422);

        return response()->json(['data' => app(MercadoPagoMarketplace::class)->terminals($a)]);
    }

    public function terminalPdvMode(Request $r, int $workshop): JsonResponse
    {
        $m = $this->member($r, $workshop, 'branches.manage');
        $d = $r->validate(['terminal_id' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9_\-]+$/']]);
        $a = $this->charges->account($m->workshop_id) ?? throw new TrackingException('mp_not_connected', 'Conecte a conta Mercado Pago da marcenaria primeiro.', 422);
        app(MercadoPagoMarketplace::class)->setPdvMode($a, $d['terminal_id']);
        $this->audit->log('marcenaria.mp_terminal_pdv', $m->workshop, ['terminal' => $d['terminal_id']], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    // ------------------------------------------------------------------ trocas, crédito, vale e e-mail (ADR-075)

    public function returnItems(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, null);
        $this->any($m, ['pos.cancel', 'refunds.manage']);
        $d = $r->validate(['items' => ['required', 'array', 'min:1', 'max:300'], 'items.*.item_id' => ['required', 'integer'], 'items.*.quantity' => ['required', 'numeric', 'min:0.001'],
            'refund_to' => ['required', 'in:cash,store_credit,voucher'], 'reason' => ['required', 'string', 'min:5', 'max:300'], 'session_id' => ['nullable', 'integer'],
            'voucher_expires_on' => ['nullable', 'date', 'after:today']]);

        return response()->json(['data' => $this->pos->returnItems($m, $id, $d['items'], $d['refund_to'], $d['reason'], $d['session_id'] ?? null, $d['voucher_expires_on'] ?? null)], 201);
    }

    public function emailReceipt(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $d = $r->validate(['email' => ['nullable', 'email', 'max:160']]);
        $s = PosSale::where('workshop_id', $m->workshop_id)->whereIn('status', ['completed', 'cancelled'])->findOrFail($id);
        $to = $d['email'] ?? $s->customer?->email ?? throw new TrackingException('email_required', 'Informe o e-mail do cliente.', 422);
        $this->pos->emailReceipt($s, $to);
        $this->audit->log('marcenaria.pos_receipt_email', $s, [], $r->user()->id);

        return response()->json(['data' => ['ok' => true]]);
    }

    public function customerCredit(Request $r, int $workshop, int $id): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $c = Customer::where('workshop_id', $m->workshop_id)->findOrFail($id);

        return response()->json(['data' => ['balance_cents' => $this->credits->balance($m->workshop_id, $c->id), 'email' => $m->can('customers.view') ? $c->email : null]]);
    }

    public function voucher(Request $r, int $workshop, string $code): JsonResponse
    {
        $m = $this->member($r, $workshop, 'pos.sell');
        $v = $this->credits->findVoucher($m->workshop_id, $code);

        return response()->json(['data' => ['code' => $v->code, 'balance_cents' => (int) $v->balance_cents, 'expires_on' => $v->expires_on?->toDateString()]]);
    }
}
