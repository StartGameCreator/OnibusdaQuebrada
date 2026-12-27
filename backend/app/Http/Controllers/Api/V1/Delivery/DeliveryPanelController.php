<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\Promotion;
use App\Domains\Delivery\Models\Review;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Payments\DlMercadoPago;
use App\Domains\Delivery\Services\CommercialService;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\MenuService;
use App\Domains\Delivery\Services\PromoService;
use App\Domains\Delivery\Services\ReportService;
use App\Domains\Delivery\Services\ReviewService;
use App\Domains\Delivery\Services\StoreService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/** Painel da loja (ADR-107): cadastro, funcionamento, cardápio, promoções, pagamentos, avaliações, equipe e relatórios. Toda rota passa por DlAccess::store. */
class DeliveryPanelController extends Controller
{
    private const PHOTO = ['required', 'file', 'image', 'max:12288'];

    public function __construct(private readonly DlAccess $access, private readonly StoreService $stores, private readonly MenuService $menu, private readonly DlMercadoPago $mp, private readonly AuditLogger $audit) {}

    private function out(Request $r, Store $s, int $status = 200): JsonResponse
    {
        $s->refresh()->load([...DlView::CARD_WITH, 'plan']);

        return response()->json(['data' => DlView::manage($s, $this->stores->missing($s), DlAccess::storePerms($r->user(), $s), $this->mp->account($s->id) !== null) + ['network_ready' => $this->stores->networkReady($s)]], $status);
    }

    public function mine(Request $r): JsonResponse
    {
        $u = $r->user();
        $roles = Member::where('user_id', $u->id)->where('status', 'active')->pluck('role', 'store_id');

        return response()->json(['data' => ['stores' => Store::with(DlView::CARD_WITH)->whereIn('id', $roles->keys())->orderBy('name')->get()->map(fn ($s) => ['id' => $s->id, 'name' => $s->name, 'slug' => $s->slug, 'logo' => DlView::img($s->logo_path), 'city' => $s->municipality?->name, 'status' => $s->status, 'status_label' => DlCatalog::STORE_STATUS[$s->status],
            'open' => StoreService::openNow($s), 'role' => DlCatalog::MEMBER_ROLES[$roles[$s->id]]]),
            'invites' => Member::with('store:id,name')->where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->get()->filter(fn ($m) => $m->store)->map(fn ($m) => ['id' => $m->id, 'store' => $m->store->name, 'role' => DlCatalog::MEMBER_ROLES[$m->role]])->values()]]);
    }

    private function rules(): array
    {
        $s = fn (int $max) => ['sometimes', 'nullable', 'string', "max:{$max}"];

        return ['legal_name' => $s(160), 'responsible_name' => $s(120), 'document' => $s(25), 'email' => ['sometimes', 'nullable', 'email', 'max:190'], 'phone' => $s(25), 'whatsapp' => $s(25), 'about' => $s(1500), 'address' => $s(200), 'address_number' => $s(20), 'complement' => $s(100), 'neighborhood' => $s(120), 'zip' => $s(10),
            'municipality_id' => ['sometimes', 'nullable', 'integer', 'exists:municipalities,id'], 'lat' => ['sometimes', 'nullable', 'numeric', 'between:-34,6'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:-75,-28'], 'category_ids' => ['sometimes', 'array', 'max:6'], 'category_ids.*' => ['integer'], 'main_category_id' => ['sometimes', 'nullable', 'integer']];
    }

    public function create(Request $r): JsonResponse
    {
        return $this->out($r, $this->stores->create($r->user(), $r->validate(['name' => ['required', 'string', 'min:2', 'max:120']] + $this->rules())), 201);
    }

    public function show(Request $r, int $store, ReportService $reports): JsonResponse
    {
        $s = $this->access->store($r->user(), $store);
        $out = $this->out($r, $s);
        if (Member::where('store_id', $s->id)->where('user_id', $r->user()->id)->where('status', 'active')->exists()) {
            $out->setData(['data' => $out->getData(true)['data'] + ['now' => $reports->now($s)]]);
        }

        return $out;
    }

    public function update(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'profile');

        return $this->out($r, $this->stores->update($s, $r->validate(['name' => ['sometimes', 'string', 'min:2', 'max:120']] + $this->rules()), $r->user()->id));
    }

    /** PATCH /delivery/painel/{id}/funcionamento — horários, entrega, pagamento na porta e fidelidade. */
    public function operation(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'profile');
        $d = $r->validate(['hours' => ['sometimes', 'array'], 'pickup' => ['sometimes', 'boolean'], 'delivers' => ['sometimes', 'boolean'], 'delivery_mode' => ['sometimes', 'in:own,network'], 'freight' => ['sometimes', 'array'], 'min_order_cents' => ['sometimes', 'integer', 'between:0,1000000'], 'prep_min' => ['sometimes', 'integer', 'between:1,600'],
            'prep_max' => ['sometimes', 'integer', 'between:1,600'], 'max_open_orders' => ['sometimes', 'nullable', 'integer', 'between:1,500'], 'auto_accept' => ['sometimes', 'boolean'], 'online_payment' => ['sometimes', 'boolean'], 'door_payments' => ['sometimes', 'array'], 'door_payments.*' => ['in:cash,card,pix'], 'loyalty' => ['sometimes', 'array']]);

        return $this->out($r, $this->stores->operation($s, $d, $r->user()->id));
    }

    public function zones(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'profile');
        $d = $r->validate(['zones' => ['present', 'array', 'max:300'], 'zones.*.municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'zones.*.neighborhood' => ['required', 'string', 'max:120'], 'zones.*.fee_cents' => ['required', 'integer', 'between:0,20000'], 'zones.*.blocked' => ['nullable', 'boolean']]);
        $this->stores->zones($s, $d['zones'], $r->user()->id);

        return $this->out($r, $s);
    }

    public function submit(Request $r, int $store): JsonResponse
    {
        return $this->out($r, $this->stores->submit($this->access->store($r->user(), $store, 'profile'), $r->user()->id));
    }

    /** POST /delivery/painel/{id}/pausar — quem atende pedidos também pode, na correria. */
    public function pause(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|profile');
        $d = $r->validate(['on' => ['required', 'boolean'], 'minutes' => ['nullable', 'integer', 'between:5,1440']]);
        $this->stores->pause($s, $d['on'], $d['minutes'] ?? null, $r->user()->id);

        return $this->out($r, $s);
    }

    public function destroy(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'profile');
        abort_unless($s->owner_user_id === $r->user()->id, 403, 'Só o responsável pode apagar a loja.');
        $this->stores->delete($s, $r->user()->id);

        return response()->json(['ok' => true]);
    }

    public function image(Request $r, int $store, string $which): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'profile');
        $r->validate(['photo' => self::PHOTO]);
        $which === 'logo' ? $this->stores->logo($s, $r->file('photo')) : $this->stores->cover($s, $r->file('photo'));

        return $this->out($r, $s);
    }

    // ------------------------------------------------------------------ cardápio

    public function menu(Request $r, int $store): JsonResponse
    {
        return $this->menuOut($this->access->store($r->user(), $store, 'menu'));
    }

    private function menuOut(Store $s, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['sections' => $s->sections()->get(['id', 'name', 'active', 'position']), 'products' => $s->products()->with('groups.options')->get()->map(fn ($p) => DlView::manageProduct($p))]], $status);
    }

    public function saveSection(Request $r, int $store, ?int $id = null): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $this->menu->saveSection($s, $r->validate(['name' => ['required', 'string', 'min:1', 'max:80'], 'active' => ['nullable', 'boolean']]), $id);

        return $this->menuOut($s, $id ? 200 : 201);
    }

    public function deleteSection(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $this->menu->deleteSection($s, $id);

        return $this->menuOut($s);
    }

    public function reorder(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $this->menu->reorder($s, $r->validate(['sections' => ['sometimes', 'array', 'max:100'], 'sections.*' => ['integer'], 'products' => ['sometimes', 'array', 'max:1000'], 'products.*' => ['integer']]));

        return $this->menuOut($s);
    }

    public function saveProduct(Request $r, int $store, ?int $id = null): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:120'], 'description' => ['nullable', 'string', 'max:800'], 'sku' => ['nullable', 'string', 'max:40'], 'section_id' => ['nullable', 'integer'], 'kind' => ['sometimes', 'in:simple,combo'], 'price_cents' => ['required', 'integer', 'between:0,10000000'], 'promo_cents' => ['nullable', 'integer', 'between:0,10000000'],
            'promo_until' => ['nullable', 'date'], 'prep_min' => ['nullable', 'integer', 'between:1,600'], 'max_qty' => ['nullable', 'integer', 'between:1,99'], 'allow_note' => ['sometimes', 'boolean'], 'adults_only' => ['sometimes', 'boolean'], 'track_stock' => ['sometimes', 'boolean'], 'stock' => ['sometimes', 'integer', 'between:0,1000000'],
            'active' => ['sometimes', 'boolean'], 'sold_out' => ['sometimes', 'boolean'], 'groups' => ['sometimes', 'array', 'max:20'], 'groups.*.id' => ['nullable', 'integer'], 'groups.*.name' => ['required', 'string', 'max:80'], 'groups.*.kind' => ['required', Rule::in(array_keys(DlCatalog::GROUP_KINDS))], 'groups.*.min' => ['required', 'integer', 'between:0,50'],
            'groups.*.max' => ['required', 'integer', 'between:1,50'], 'groups.*.pricing' => ['nullable', 'in:sum,max,average'], 'groups.*.options' => ['required', 'array', 'min:1', 'max:100'], 'groups.*.options.*.id' => ['nullable', 'integer'], 'groups.*.options.*.name' => ['required', 'string', 'max:100'], 'groups.*.options.*.price_cents' => ['nullable', 'integer', 'between:0,1000000'],
            'groups.*.options.*.max_qty' => ['nullable', 'integer', 'between:1,50'], 'groups.*.options.*.active' => ['nullable', 'boolean']]);
        $p = $this->menu->saveProduct($s, $d, $id, $r->user()->id);

        return response()->json(['data' => DlView::manageProduct($p->refresh()->load('groups.options'))], $id ? 200 : 201);
    }

    /** PATCH — esgotado, ativo ou estoque num toque; a cozinha também usa. */
    public function quickProduct(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu|orders|kitchen');
        $p = $this->menu->quick($s, $id, $r->validate(['sold_out' => ['sometimes', 'boolean'], 'active' => ['sometimes', 'boolean'], 'stock' => ['sometimes', 'integer', 'between:0,1000000']]));

        return response()->json(['data' => DlView::manageProduct($p->load('groups.options'))]);
    }

    public function productPhoto(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $r->validate(['photo' => self::PHOTO]);

        return response()->json(['data' => DlView::manageProduct($this->menu->photo($s, $id, $r->file('photo'))->load('groups.options'))]);
    }

    public function duplicateProduct(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');

        return response()->json(['data' => DlView::manageProduct($this->menu->duplicate($s, $id, $r->user()->id)->refresh()->load('groups.options'))], 201);
    }

    public function deleteProduct(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'menu');
        $this->menu->deleteProduct($s, $id, $r->user()->id);

        return $this->menuOut($s);
    }

    // ------------------------------------------------------------------ cupons e promoções

    public function promos(Request $r, int $store): JsonResponse
    {
        return $this->promosOut($this->access->store($r->user(), $store, 'promos'));
    }

    private function promosOut(Store $s, int $status = 200): JsonResponse
    {
        return response()->json(['data' => ['coupons' => Coupon::where('store_id', $s->id)->orderByDesc('id')->get()->map(fn ($c) => DlView::manageCoupon($c)), 'promotions' => Promotion::where('store_id', $s->id)->orderByDesc('id')->get()->map(fn ($p) => $p->toArray() + ['label' => DlView::promoLabel(['kind' => $p->kind, 'value' => $p->value, 'product_ids' => $p->product_ids, 'min' => $p->min_cents])]),
            'products' => $s->products()->get(['id', 'name'])]], $status);
    }

    public static function couponRules(): array
    {
        return PromoService::rules() + ['code' => ['required', 'string', 'max:40'], 'title' => ['required', 'string', 'max:100'], 'max_discount_cents' => ['nullable', 'integer', 'between:1,10000000'], 'first_order' => ['nullable', 'boolean'], 'total_limit' => ['nullable', 'integer', 'between:1,1000000'], 'per_user' => ['nullable', 'integer', 'between:1,1000'],
            'stackable' => ['nullable', 'boolean'], 'listed' => ['nullable', 'boolean']];
    }

    public function saveCoupon(Request $r, int $store, PromoService $promos, ?int $id = null): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'promos');
        $promos->saveCoupon($s, $r->validate(self::couponRules()), $id, $r->user()->id);

        return $this->promosOut($s, $id ? 200 : 201);
    }

    public function deleteCoupon(Request $r, int $store, int $id, PromoService $promos): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'promos');
        $promos->deleteCoupon($s, $id, $r->user()->id);

        return $this->promosOut($s);
    }

    public function savePromotion(Request $r, int $store, PromoService $promos, ?int $id = null): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'promos');
        $promos->savePromotion($s, $r->validate(PromoService::rules() + ['name' => ['required', 'string', 'max:100'], 'product_ids' => ['nullable', 'array', 'max:300'], 'product_ids.*' => ['integer'], 'days' => ['nullable', 'array'], 'days.*' => ['string', 'size:3'], 'from_time' => ['nullable', 'date_format:H:i'], 'to_time' => ['nullable', 'date_format:H:i']]), $id, $r->user()->id);

        return $this->promosOut($s, $id ? 200 : 201);
    }

    public function deletePromotion(Request $r, int $store, int $id, PromoService $promos): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'promos');
        $promos->deletePromotion($s, $id, $r->user()->id);

        return $this->promosOut($s);
    }

    // ------------------------------------------------------------------ meus pagamentos (Mercado Pago da loja)

    /** GET /delivery/painel/{id}/pagamentos — situação da conta, transações desta loja e acerto. Nenhum token sai daqui. */
    public function payments(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'payments');
        $f = $r->validate(['status' => ['nullable', Rule::in(array_keys(DlCatalog::PAYMENT_STATUS))], 'page' => ['nullable', 'integer', 'min:1']]);
        $a = PaymentAccount::where('store_id', $s->id)->first();
        $p = Payment::with('order:id,code')->where('store_id', $s->id)->when($f['status'] ?? null, fn ($q, $x) => $q->where('status', $x))->orderByDesc('id')->paginate(30);

        return response()->json(['data' => ['available' => $this->mp->configured(), 'checkout_enabled' => $this->mp->checkoutEnabled(), 'online_payment' => $s->online_payment, 'can_connect' => in_array('mp', DlAccess::storePerms($r->user(), $s), true),
            'account' => $a ? ['status' => $a->status, 'mp_user_id' => $a->mp_user_id, 'live_mode' => $a->live_mode, 'connected_at' => DlView::iso($a->connected_at), 'expires_at' => DlView::iso($a->expires_at)] : null, 'commission_mode' => DlSettings::commissionMode(), 'ledger' => CommercialService::balance($s->id),
            'rows' => collect($p->items())->map(fn ($x) => DlView::payment($x))], 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    public function connect(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'mp');

        return response()->json(['data' => ['url' => $this->mp->authorizeUrl($s, $r->user()->id)]]);
    }

    /** Desligar não cancela o que já foi pago; pedido novo deixa de oferecer pagamento pelo site. */
    public function disconnect(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'mp');
        PaymentAccount::where('store_id', $s->id)->first()?->update(['status' => 'disconnected', 'access_token' => null, 'refresh_token' => null, 'expires_at' => null]);
        $s->update(['online_payment' => false]);
        $this->audit->log('delivery.mp_disconnected', $s, [], $r->user()->id);

        return $this->payments($r, $store);
    }

    // ------------------------------------------------------------------ avaliações, relatórios e equipe

    public function reviews(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'reviews');
        $p = Review::with(['user:id,name', 'order:id,code'])->where('store_id', $s->id)->orderByDesc('id')->paginate(20);

        return response()->json(['data' => collect($p->items())->map(fn ($x) => DlView::review($x, true)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage(), 'average' => DlView::stars($s->rating_avg)]]);
    }

    public function reply(Request $r, int $store, int $id, ReviewService $reviews): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'reviews');
        $reviews->reply($s, $id, $r->validate(['reply' => ['nullable', 'string', 'max:1000']])['reply'] ?? null, $r->user()->id);

        return $this->reviews($r, $store);
    }

    public function reports(Request $r, int $store, ReportService $reports): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'reports');

        return response()->json(['data' => $reports->summary($s, $r->validate(['period' => ['nullable', Rule::in(array_keys(ReportService::PERIODS))]])['period'] ?? 'month')]);
    }

    public function export(Request $r, int $store, string $what, ReportService $reports): Response
    {
        $s = $this->access->store($r->user(), $store, 'reports');
        $period = $r->validate(['period' => ['nullable', Rule::in(array_keys(ReportService::PERIODS))]])['period'] ?? 'month';
        $this->audit->log('delivery.report_exported', $s, ['what' => $what, 'period' => $period], $r->user()->id);

        return response($reports->csv($s, $what, $period), 200, ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$s->slug}-{$what}.csv\"", 'Cache-Control' => 'no-store']);
    }

    public function team(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'team');

        return response()->json(['data' => $s->members()->with('user:id,name')->orderBy('id')->get()->map(fn ($m) => ['id' => $m->id, 'name' => $m->user?->name, 'email' => $m->invited_email, 'role' => $m->role, 'role_label' => DlCatalog::MEMBER_ROLES[$m->role], 'status' => $m->status])]);
    }

    public function invite(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'team');
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'role' => ['required', Rule::in(array_diff(array_keys(DlCatalog::MEMBER_ROLES), ['owner']))]]);
        $this->stores->invite($s, $d['email'], $d['role'], $r->user()->id);

        return $this->team($r, $store)->setStatusCode(201);
    }

    public function removeMember(Request $r, int $store, int $id): JsonResponse
    {
        $this->stores->removeMember($this->access->store($r->user(), $store, 'team'), $id, $r->user()->id);

        return $this->team($r, $store);
    }

    public function answerInvite(Request $r, int $id): JsonResponse
    {
        $this->stores->answerInvite($r->user(), $id, $r->validate(['accept' => ['required', 'boolean']])['accept']);

        return $this->mine($r);
    }
}
