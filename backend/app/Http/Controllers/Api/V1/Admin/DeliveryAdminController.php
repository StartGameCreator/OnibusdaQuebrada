<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domains\Administration\Models\AuditLog;
use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Category;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\CourierDoc;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Report;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Services\CourierService;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\MarketService;
use App\Domains\Delivery\Services\OrderService;
use App\Domains\Delivery\Services\ReportService;
use App\Domains\Delivery\Services\ReviewService;
use App\Domains\Delivery\Services\StoreService;
use App\Domains\Delivery\Services\TicketService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Identity\Enums\RoleSlug;
use App\Domains\Identity\Models\Role;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\PrivateFiles;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Administração do Delivery Food (ADR-107): lojas, entregadores, pedidos, moderação, atendimento, categorias, cidades, pessoas e auditoria. */
class DeliveryAdminController extends Controller
{
    public function __construct(private readonly AuditLogger $audit, private readonly StoreService $stores) {}

    public static function guard(Request $r, string $perm): void
    {
        abort_unless(DlAccess::staff($r->user(), $perm), 403);
    }

    private function log(Request $r, string $action, $subject = null, array $ctx = []): void
    {
        $this->audit->log("delivery.{$action}", $subject, $ctx, $r->user()->id);
        StoreService::forgetCache();
    }

    public static function page(LengthAwarePaginator $p, callable $map): JsonResponse
    {
        return response()->json(['data' => collect($p->items())->map($map)->values(), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    /** GET /admin/delivery — indicadores, permissões da pessoa e listas dos formulários. */
    public function overview(Request $r, ReportService $reports): JsonResponse
    {
        $perms = DlAccess::perms($r->user());
        abort_if($perms === [], 403);
        $n = fn (string $table) => DB::table($table)->selectRaw('status, COUNT(*) AS n')->when($table === 'dl_stores', fn ($q) => $q->whereNull('deleted_at'))->groupBy('status')->pluck('n', 'status');

        return response()->json(['data' => ['perms' => $perms, 'stores' => $n('dl_stores'), 'couriers' => $n('dl_couriers'), 'couriers_online' => Courier::where('online', true)->count(), 'orders' => $n('dl_orders'), 'open_reports' => Report::where('status', 'open')->count(), 'open_tickets' => Ticket::where('status', 'open')->count(),
            'refunds_waiting' => Order::where('status', 'refund_requested')->count(), 'month' => in_array('reports', $perms, true) ? $reports->summary(null, 'month') : null,
            'lists' => ['store_status' => DlCatalog::STORE_STATUS, 'courier_status' => DlCatalog::COURIER_STATUS, 'order_status' => OrderFlow::LABELS, 'payment_status' => DlCatalog::PAYMENT_STATUS, 'icons' => DlCatalog::ICONS, 'reasons' => DlCatalog::REPORT_REASONS, 'docs' => DlCatalog::DOCS]]]);
    }

    // ------------------------------------------------------------------ lojas

    public function stores(Request $r): JsonResponse
    {
        abort_unless(DlAccess::staff($r->user(), 'stores') || DlAccess::staff($r->user(), 'marketing') || DlAccess::staff($r->user(), 'commercial'), 403);
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(DlCatalog::STORE_STATUS))], 'municipality_id' => ['nullable', 'integer'], 'category_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Store::with([...DlView::CARD_WITH, 'owner:id,name', 'plan:id,name'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['municipality_id'] ?? null, fn ($x, $m) => $x->where('municipality_id', $m))->when($f['category_id'] ?? null, fn ($x, $c) => $x->whereHas('categories', fn ($y) => $y->where('dl_categories.id', $c)))
            ->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->whereLikeText('name', MarketService::like($t))->orWhereLikeText('neighborhood', MarketService::like($t))))->orderByRaw("CASE status WHEN 'pending' THEN 0 WHEN 'reviewing' THEN 1 ELSE 2 END")->orderByDesc('id');

        return self::page($q->paginate(30), fn (Store $s) => DlView::card($s) + ['status' => $s->status, 'status_label' => DlCatalog::STORE_STATUS[$s->status], 'paused' => $s->isPaused(), 'owner' => $s->owner?->name, 'submitted_at' => DlView::iso($s->submitted_at), 'plan' => $s->plan?->name, 'sold_count' => $s->sold_count, 'featured_until' => $s->featured_until?->format('Y-m-d'), 'needs_license' => $this->stores->needsLicense($s)]);
    }

    /** POST /admin/delivery/lojas — cadastro feito pela equipe para uma conta que já entrou na Daquebrada. */
    public function createStore(Request $r): JsonResponse
    {
        self::guard($r, 'stores');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'owner_email' => ['required', 'email', 'max:190']]);
        $owner = User::whereRaw('lower(email) = ?', [mb_strtolower($d['owner_email'])])->first();
        abort_unless((bool) $owner, 422, 'O responsável precisa entrar uma vez na Daquebrada com este e-mail antes do cadastro.');
        $s = $this->stores->create($owner, ['name' => $d['name']]);
        $this->log($r, 'store_created_by_staff', $s);

        return response()->json(['data' => ['id' => $s->id]], 201);
    }

    public function store(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'stores');
        $s = Store::with([...DlView::CARD_WITH, 'owner:id,name,email', 'plan'])->findOrFail($id);
        $this->audit->log('delivery.store_viewed', $s, [], $r->user()->id);      // a tela mostra dados do responsável

        return response()->json(['data' => DlView::manage($s, $this->stores->missing($s), ['profile'], $s->paymentAccount?->status === 'connected') + ['owner' => $s->owner?->only('name', 'email'), 'needs_license' => $this->stores->needsLicense($s), 'categories' => $s->categories->pluck('name'), 'city' => $s->municipality?->name, 'panel_url' => DlView::site("/painel/{$s->id}"),
            'products' => $s->products()->count(), 'twins' => $s->document_hash ? Store::withTrashed()->where('document_hash', $s->document_hash)->where('id', '!=', $s->id)->limit(5)->get(['id', 'name', 'status']) : []]]);
    }

    public function decideStore(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'stores');
        $d = $r->validate(['decision' => ['required', 'in:review,approve,reject,suspend'], 'note' => ['nullable', 'string', 'max:400']]);
        $s = $this->stores->decide(Store::findOrFail($id), $d['decision'], $d['note'] ?? null, $r->user()->id);

        return response()->json(['data' => ['status' => $s->status, 'status_label' => DlCatalog::STORE_STATUS[$s->status]]]);
    }

    /** Licença de categoria regulada (farmácia): registra o que foi conferido, ou desfaz e tira do ar. */
    public function license(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'stores');
        $d = $r->validate(['ok' => ['required', 'boolean'], 'note' => ['required', 'string', 'min:10', 'max:200']], ['note.*' => 'Descreva o que foi conferido (número da licença e do responsável técnico).']);
        $s = Store::findOrFail($id);
        $s->update(['license_verified_at' => $d['ok'] ? now() : null, 'license_note' => DlCatalog::clean($d['note'], 200)]);
        if (! $d['ok'] && $s->status === 'approved' && $this->stores->needsLicense($s)) {
            $s->update(['status' => 'suspended', 'review_note' => 'Licença não confirmada: '.DlCatalog::clean($d['note'], 200)]);
        }
        $this->log($r, 'license_decided', $s, $d);

        return response()->json(['data' => ['status' => $s->status, 'needs_license' => $this->stores->needsLicense($s)]]);
    }

    public function deleteStore(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'stores');
        $this->stores->delete(Store::findOrFail($id), $r->user()->id);

        return response()->json(['ok' => true]);
    }

    /** POST — a equipe liga depois de combinar e receber; nada é cobrado aqui. */
    public function feature(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'marketing');
        $until = $r->validate(['until' => ['present', 'nullable', 'date_format:Y-m-d', 'after:today']])['until'];
        $s = Store::findOrFail($id);
        $s->update(['featured_until' => $until ? "{$until} 23:59:59" : null]);
        $this->log($r, 'featured', $s, ['until' => $until]);

        return response()->json(['data' => ['featured_until' => $s->featured_until?->format('Y-m-d')]]);
    }

    // ------------------------------------------------------------------ entregadores

    public function couriers(Request $r): JsonResponse
    {
        self::guard($r, 'couriers');
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(DlCatalog::COURIER_STATUS))], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Courier::with(['municipality:id,name,uf', 'docs'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['q'] ?? null, fn ($x, $t) => $x->whereLikeText('name', MarketService::like($t)))->orderByRaw("CASE status WHEN 'pending' THEN 0 ELSE 1 END")->orderByDesc('id');

        return self::page($q->paginate(30), fn (Courier $c) => ['id' => $c->id, 'name' => $c->name, 'city' => $c->municipality ? "{$c->municipality->name}/{$c->municipality->uf}" : null, 'vehicle' => DlCatalog::VEHICLES[$c->vehicle], 'plate' => $c->plate, 'network' => $c->network, 'status' => $c->status, 'status_label' => DlCatalog::COURIER_STATUS[$c->status], 'review_note' => $c->review_note,
            'online' => $c->online, 'rating' => DlView::stars($c->rating_avg), 'done_count' => $c->done_count, 'docs' => $c->docs->filter(fn ($d) => $d->path)->map(fn ($d) => ['id' => $d->id, 'label' => DlCatalog::DOCS[$d->kind]])->values()]);
    }

    /** Dados pessoais só ao abrir a ficha, com registro. */
    public function courier(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'couriers');
        $c = Courier::with('user:id,email')->findOrFail($id);
        $this->audit->log('delivery.courier_viewed', $c, [], $r->user()->id);

        return response()->json(['data' => ['id' => $c->id, 'cpf' => $c->cpf, 'phone' => $c->phone, 'email' => $c->user?->email, 'vehicle_model' => $c->vehicle_model]]);
    }

    public function courierDoc(Request $r, int $id): Response
    {
        self::guard($r, 'couriers');
        $d = CourierDoc::whereNotNull('path')->findOrFail($id);
        $this->audit->log('delivery.courier_doc_viewed', $d->courier, ['kind' => $d->kind], $r->user()->id);

        return PrivateFiles::respond(null, $d->path, "{$d->kind}-{$d->courier_id}", $d->mime, true);
    }

    public function decideCourier(Request $r, int $id, CourierService $couriers): JsonResponse
    {
        self::guard($r, 'couriers');
        $d = $r->validate(['decision' => ['required', 'in:approve,reject,block,unblock'], 'note' => ['nullable', 'string', 'max:400']]);
        $c = Courier::findOrFail($id);
        $couriers->decide($c, $d['decision'], $d['note'] ?? null, $r->user()->id);

        return response()->json(['data' => ['status' => $c->status, 'status_label' => DlCatalog::COURIER_STATUS[$c->status]]]);
    }

    // ------------------------------------------------------------------ pedidos e atendimento

    /** Lista sem nome, telefone nem endereço: a equipe acompanha a operação, não o cliente. */
    public function orders(Request $r): JsonResponse
    {
        self::guard($r, 'orders');
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(OrderFlow::LABELS))], 'store_id' => ['nullable', 'integer'], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Order::with(['store:id,name,slug,deleted_at', 'delivery'])->when($f['status'] ?? null, fn ($x, $s) => $x->where('status', $s))->when($f['store_id'] ?? null, fn ($x, $s) => $x->where('store_id', $s))
            ->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->where('code', strtoupper(trim($t)))->orWhereHas('store', fn ($y) => $y->whereLikeText('name', MarketService::like($t)))));

        return self::page($q->orderByDesc('id')->paginate(30), fn (Order $o) => $this->orderRow($o));
    }

    private function orderRow(Order $o): array
    {
        return ['id' => $o->id, 'code' => $o->code, 'store' => $o->store?->only('id', 'name', 'slug'), 'status' => $o->status, 'status_label' => OrderFlow::LABELS[$o->status], 'kind' => $o->kind, 'mode' => $o->delivery_mode ? DlCatalog::MODES[$o->delivery_mode] : null, 'pay_method_label' => DlCatalog::PAY_METHODS[$o->pay_method], 'pay_status_label' => DlCatalog::PAY_STATUS[$o->pay_status],
            'total_cents' => $o->total_cents, 'commission_cents' => $o->commission_cents, 'neighborhood' => $o->neighborhood, 'created_at' => DlView::iso($o->created_at), 'close_reason' => $o->close_reason, 'closed_by' => $o->closed_by];
    }

    public function order(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'orders');
        $o = Order::with(['store', 'items', 'events.user:id,name', 'payments.order:id,code', 'delivery.courier'])->findOrFail($id);
        $this->audit->log('delivery.order_viewed', $o, [], $r->user()->id);

        return response()->json(['data' => $this->orderRow($o) + ['subtotal_cents' => $o->subtotal_cents, 'delivery_cents' => $o->delivery_cents, 'discounts' => $o->discounts, 'terms' => $o->terms, 'items' => $o->items->map->only('name', 'qty', 'total_cents', 'options'), 'courier' => $o->delivery?->courier?->name, 'courier_pay_cents' => $o->delivery?->pay_cents,
            'payments' => $o->payments->map(fn ($p) => DlView::payment($p)), 'can_cancel' => OrderFlow::can(OrderService::context($o), $o->status, 'cancelled', 'staff'),
            'history' => $o->events->map(fn ($e) => ['status' => OrderFlow::LABELS[$e->to_status], 'actor' => $e->actor, 'by' => $e->actor === 'customer' ? null : DlView::by($e->user), 'note' => $e->note, 'at' => DlView::iso($e->created_at)])]]);
    }

    public function cancelOrder(Request $r, int $id, OrderService $orders): JsonResponse
    {
        self::guard($r, 'orders');
        $reason = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.*' => 'Escreva o motivo: cliente e loja veem este texto.'])['reason'];
        $o = $orders->move(Order::findOrFail($id), 'cancelled', 'staff', $r->user()->id, DlCatalog::clean($reason, 300));
        $this->log($r, 'order_cancelled', $o, ['reason' => $reason]);

        return $this->order($r, $id);
    }

    public function tickets(Request $r): JsonResponse
    {
        self::guard($r, 'support');
        $s = $r->validate(['status' => ['nullable', 'in:open,answered,closed']])['status'] ?? 'open';

        return self::page(Ticket::with(['order:id,code', 'store:id,name', 'messages'])->where('status', $s)->orderBy('updated_at')->paginate(30), fn ($t) => DlView::ticket($t, true));
    }

    public function answerTicket(Request $r, int $id, TicketService $tickets): JsonResponse
    {
        self::guard($r, 'support');
        $d = $r->validate(['body' => ['nullable', 'string', 'max:1500'], 'close' => ['nullable', 'boolean']]);
        $t = Ticket::with('order')->findOrFail($id);
        empty($d['body']) || $tickets->say($t, 'staff', $r->user(), $d['body']);
        empty($d['close']) || $tickets->close($t);
        $this->log($r, 'ticket_answered', $t);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ moderação

    public function reviews(Request $r): JsonResponse
    {
        self::guard($r, 'moderation');
        $f = $r->validate(['hidden' => ['nullable', 'boolean'], 'q' => ['nullable', 'string', 'max:80']]);
        $q = Review::with(['store:id,name,slug', 'user:id,name', 'order:id,code'])->whereHas('store')->when(! empty($f['hidden']), fn ($x) => $x->where('status', 'hidden'))->when($f['q'] ?? null, fn ($x, $t) => $x->whereHas('store', fn ($w) => $w->whereLikeText('name', MarketService::like($t))));

        return self::page($q->orderByDesc('id')->paginate(24), fn (Review $x) => DlView::review($x, true) + ['store' => $x->store->only('id', 'name', 'slug')]);
    }

    public function hide(Request $r, string $target, int $id, ReviewService $reviews): JsonResponse
    {
        self::guard($r, 'moderation');
        $on = $r->validate(['on' => ['required', 'boolean']])['on'];
        $reviews->visible($target, $id, ! $on);
        $this->log($r, $on ? 'content_hidden' : 'content_shown', null, ['target' => $target, 'id' => $id]);

        return response()->json(['data' => ['hidden' => $on]]);
    }

    public function reports(Request $r): JsonResponse
    {
        self::guard($r, 'moderation');
        $s = $r->validate(['status' => ['nullable', 'in:open,accepted,dismissed']])['status'] ?? 'open';

        return self::page(Report::with('store:id,name,slug')->where('status', $s)->orderBy('id')->paginate(30), fn (Report $x) => $x->only('id', 'target', 'target_id', 'note', 'snapshot', 'status') + ['reason' => DlCatalog::REPORT_REASONS[$x->reason] ?? $x->reason, 'store' => $x->store?->only('id', 'name', 'slug'), 'created_at' => DlView::iso($x->created_at)]);
    }

    public function decideReport(Request $r, int $id, ReviewService $reviews): JsonResponse
    {
        self::guard($r, 'moderation');
        $reviews->decide(Report::where('status', 'open')->findOrFail($id), $r->validate(['accept' => ['required', 'boolean']])['accept'], $r->user()->id);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ categorias e cidades

    public function categories(Request $r): JsonResponse
    {
        self::guard($r, 'catalog');
        $n = DB::table('dl_store_category')->selectRaw('category_id, COUNT(*) AS n')->groupBy('category_id')->pluck('n', 'category_id');

        return response()->json(['data' => Category::orderBy('position')->orderBy('name')->get()->map(fn ($c) => $c->only('id', 'slug', 'name', 'icon', 'regulated', 'active') + ['stores' => (int) ($n[$c->id] ?? 0)])]);
    }

    public function saveCategory(Request $r, ?int $id = null): JsonResponse
    {
        self::guard($r, 'catalog');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'icon' => ['required', Rule::in(DlCatalog::ICONS)], 'active' => ['nullable', 'boolean'], 'regulated' => ['nullable', 'boolean']]);
        $c = $id ? Category::findOrFail($id) : new Category(['position' => (int) Category::max('position') + 1]);
        $c->fill(['name' => DlCatalog::clean($d['name'], 60), 'icon' => $d['icon'], 'active' => $d['active'] ?? true, 'regulated' => $d['regulated'] ?? $c->regulated ?? false]);
        if (! $id) {
            $base = substr(Str::slug($d['name']) ?: 'categoria', 0, 50);
            for ($c->slug = $base, $i = 2; Category::where('slug', $c->slug)->exists(); $i++) {
                $c->slug = "{$base}-{$i}";
            }
        }
        $c->save();
        $this->log($r, 'category_saved', $c, $c->only(['name', 'active', 'regulated']));

        return $this->categories($r)->setStatusCode($id ? 200 : 201);
    }

    public function orderCategories(Request $r): JsonResponse
    {
        self::guard($r, 'catalog');
        $ids = $r->validate(['ids' => ['required', 'array', 'max:200'], 'ids.*' => ['integer']])['ids'];
        $rest = Category::whereNotIn('id', $ids)->orderBy('position')->orderBy('name')->pluck('id')->all();
        foreach ([...$ids, ...$rest] as $i => $id) {
            Category::whereKey($id)->update(['position' => $i + 1]);
        }
        $this->log($r, 'categories_ordered');

        return $this->categories($r);
    }

    public function deleteCategory(Request $r, int $id): JsonResponse
    {
        self::guard($r, 'catalog');
        $c = Category::findOrFail($id);
        abort_if(DB::table('dl_store_category')->where('category_id', $id)->exists(), 409, 'Há lojas nesta categoria. Desative em vez de apagar.');
        $this->log($r, 'category_deleted', $c, ['name' => $c->name]);
        $c->delete();

        return $this->categories($r);
    }

    public function cities(Request $r): JsonResponse
    {
        self::guard($r, 'catalog');
        $n = Store::live()->selectRaw('municipality_id, COUNT(*) AS n')->groupBy('municipality_id')->pluck('n', 'municipality_id');

        return response()->json(['data' => City::with('municipality:id,name,uf,slug')->orderBy('position')->orderBy('id')->get()->map(fn ($c) => $c->only('id', 'municipality_id', 'intro', 'active', 'position', 'courier_network', 'courier_rule', 'fee_limits', 'hidden_categories') + ['name' => $c->municipality?->name, 'uf' => $c->municipality?->uf, 'slug' => $c->municipality?->slug, 'stores' => (int) ($n[$c->municipality_id] ?? 0)])]);
    }

    /** Cidade, limites de taxa e regra de ganho da rede. A rede só liga com regra de ganho preenchida. */
    public function saveCity(Request $r, ?int $id = null): JsonResponse
    {
        self::guard($r, 'catalog');
        $cents = ['nullable', 'integer', 'between:0,100000'];
        $d = $r->validate(['municipality_id' => [$id ? 'prohibited' : 'required', 'integer', 'exists:municipalities,id', Rule::unique('dl_cities', 'municipality_id')], 'intro' => ['nullable', 'string', 'max:600'], 'active' => ['required', 'boolean'], 'position' => ['nullable', 'integer', 'between:0,999'], 'courier_network' => ['nullable', 'boolean'],
            'courier_rule.base_cents' => $cents, 'courier_rule.per_km_cents' => $cents, 'courier_rule.min_cents' => $cents, 'fee_limits.min_cents' => $cents, 'fee_limits.max_cents' => $cents, 'fee_limits.max_radius_km' => ['nullable', 'numeric', 'between:1,60'], 'hidden_categories' => ['nullable', 'array'], 'hidden_categories.*' => ['integer']], ['municipality_id.unique' => 'Esta cidade já está na lista.']);
        $rule = array_filter($d['courier_rule'] ?? []);
        abort_if(! empty($d['courier_network']) && empty($rule['base_cents']) && empty($rule['per_km_cents']), 422, 'Para ligar a rede de entregadores, informe quanto o entregador ganha.');
        $c = $id ? City::findOrFail($id) : new City(['municipality_id' => $d['municipality_id']]);
        $c->fill(['intro' => DlCatalog::clean($d['intro'] ?? null, 600), 'active' => $d['active'], 'position' => $d['position'] ?? $c->position ?? (int) City::max('position') + 1, 'courier_network' => ! empty($d['courier_network']), 'courier_rule' => $rule ?: null, 'fee_limits' => array_filter($d['fee_limits'] ?? []) ?: null, 'hidden_categories' => $d['hidden_categories'] ?? null])->save();
        $this->log($r, 'city_saved', $c, $c->only(['active', 'courier_network', 'courier_rule', 'fee_limits']));

        return $this->cities($r)->setStatusCode($id ? 200 : 201);
    }

    // ------------------------------------------------------------------ pessoas e auditoria

    /** GET /admin/delivery/usuarios?tipo=lojistas|clientes|entregadores|administradores */
    public function people(Request $r): JsonResponse
    {
        self::guard($r, 'people');
        $f = $r->validate(['tipo' => ['nullable', 'in:lojistas,clientes,entregadores,administradores'], 'q' => ['nullable', 'string', 'max:80']]);
        $type = $f['tipo'] ?? 'lojistas';
        $q = User::query()->when($f['q'] ?? null, fn ($x, $t) => $x->where(fn ($w) => $w->whereLikeText('name', MarketService::like($t))->orWhereLikeText('email', MarketService::like($t))));
        match ($type) {
            'lojistas' => $q->whereIn('id', Member::where('status', 'active')->whereNotNull('user_id')->select('user_id')),
            'clientes' => $q->whereIn('id', Order::whereNotNull('user_id')->select('user_id')),
            'entregadores' => $q->whereIn('id', Courier::select('user_id')),
            'administradores' => $q->whereHas('roles', fn ($x) => $x->where('slug', RoleSlug::DeliveryAdmin->value)),
        };
        $p = $q->orderBy('name')->orderBy('id')->paginate(30);
        $ids = collect($p->items())->pluck('id');
        $shops = Member::with('store:id,name')->whereIn('user_id', $ids)->where('status', 'active')->get()->groupBy('user_id');
        $orders = Order::whereIn('user_id', $ids)->selectRaw('user_id, COUNT(*) AS n')->groupBy('user_id')->pluck('n', 'user_id');

        return self::page($p, fn (User $u) => ['id' => $u->id, 'name' => $u->name, 'email' => $u->email, 'since' => $u->created_at?->format('Y-m-d'), 'orders' => (int) ($orders[$u->id] ?? 0), 'stores' => ($shops[$u->id] ?? collect())->filter(fn ($m) => $m->store)->map(fn ($m) => ['id' => $m->store_id, 'name' => $m->store->name, 'role' => DlCatalog::MEMBER_ROLES[$m->role]])->values()]);
    }

    /** Só o superadministrador nomeia ou retira administradores do Delivery Food. */
    public function addAdmin(Request $r): JsonResponse
    {
        abort_unless($r->user()->isSuperAdmin(), 403);
        $u = User::whereRaw('lower(email) = ?', [mb_strtolower($r->validate(['email' => ['required', 'email', 'max:190']])['email'])])->first();
        abort_unless((bool) $u, 422, 'Esta pessoa precisa entrar uma vez na Daquebrada com este e-mail.');
        $u->roles()->syncWithoutDetaching([Role::where('slug', RoleSlug::DeliveryAdmin->value)->firstOrFail()->id]);
        $this->log($r, 'admin_added', $u);

        return response()->json(['ok' => true], 201);
    }

    public function removeAdmin(Request $r, int $id): JsonResponse
    {
        abort_unless($r->user()->isSuperAdmin(), 403);
        $u = User::findOrFail($id);
        $u->roles()->detach(Role::where('slug', RoleSlug::DeliveryAdmin->value)->value('id'));
        $this->log($r, 'admin_removed', $u);

        return response()->json(['ok' => true]);
    }

    public function audit(Request $r): JsonResponse
    {
        self::guard($r, 'audit');
        $p = AuditLog::where('action', 'like', 'delivery.%')->orderByDesc('id')->paginate(40);
        $names = User::withTrashed()->whereIn('id', collect($p->items())->pluck('user_id')->filter())->pluck('name', 'id');

        return self::page($p, fn ($x) => ['id' => $x->id, 'action' => substr($x->action, 9), 'user' => $names[$x->user_id] ?? 'Sistema', 'subject_id' => $x->auditable_id, 'context' => $x->context, 'at' => DlView::iso($x->created_at)]);
    }
}
