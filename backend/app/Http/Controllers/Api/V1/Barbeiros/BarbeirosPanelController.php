<?php

namespace App\Http\Controllers\Api\V1\Barbeiros;

use App\Domains\Barbearia\Models\Appointment;
use App\Domains\Barbearia\Models\Block;
use App\Domains\Barbearia\Models\Campaign;
use App\Domains\Barbearia\Models\Coupon;
use App\Domains\Barbearia\Models\Member;
use App\Domains\Barbearia\Models\PaymentAccount;
use App\Domains\Barbearia\Models\Post;
use App\Domains\Barbearia\Models\QueueEntry;
use App\Domains\Barbearia\Models\Review;
use App\Domains\Barbearia\Models\Sale;
use App\Domains\Barbearia\Models\Service;
use App\Domains\Barbearia\Models\Shop;
use App\Domains\Barbearia\Models\ShopProduct;
use App\Domains\Barbearia\Models\StoreProduct;
use App\Domains\Barbearia\Payments\BbMercadoPago;
use App\Domains\Barbearia\Services\BbMedia;
use App\Domains\Barbearia\Services\BookingService;
use App\Domains\Barbearia\Services\CashService;
use App\Domains\Barbearia\Services\CrmService;
use App\Domains\Barbearia\Services\QueueService;
use App\Domains\Barbearia\Services\ShopAccess;
use App\Domains\Barbearia\Services\ShopService;
use App\Domains\Barbearia\Services\ShopView;
use App\Domains\Barbearia\Services\SocialService;
use App\Domains\Barbearia\Support\BbCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Painel da barbearia (ADR-088). Toda rota resolve o membro pela barbearia da URL e confere a permissão do papel. */
class BarbeirosPanelController extends Controller
{
    public function __construct(private readonly ShopAccess $access, private readonly ShopService $shops, private readonly BookingService $booking,
        private readonly QueueService $queue, private readonly CashService $cash, private readonly CrmService $crm, private readonly SocialService $social,
        private readonly BbMercadoPago $mp) {}

    private function tz(): string
    {
        return (string) config('onibus.barbearia.timezone', 'America/Sao_Paulo');
    }

    private function today(): string
    {
        return Carbon::now($this->tz())->format('Y-m-d');
    }

    // ------------------------------------------------------------------ entrada no painel

    public function mine(Request $r): JsonResponse
    {
        return response()->json(['data' => $this->access->mine($r->user())]);
    }

    public function create(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:3', 'max:120'], 'municipality_id' => ['nullable', 'integer', 'exists:municipalities,id'],
            'owner_display_name' => ['nullable', 'string', 'max:80'], 'owner_is_barber' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->shops->create($r->user(), $d)->id]], 201);
    }

    public function accept(Request $r, int $memberId): JsonResponse
    {
        return response()->json(['data' => ['shop_id' => $this->shops->acceptInvite($r->user(), $memberId)->shop_id]]);
    }

    /** GET /painel/{shop} — resumo do dia, permissões e o que falta para publicar. */
    public function overview(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop);
        $s = Shop::with('municipality:id,name,uf', 'photos')->findOrFail($shop);
        $tz = $this->tz();
        $day = Carbon::now($tz)->startOfDay();
        $aps = Appointment::where('shop_id', $s->id)->whereBetween('starts_at', [$day->copy()->utc(), $day->copy()->addDay()->utc()])
            ->when(! ShopAccess::can($m, 'agenda.all'), fn ($q) => $q->where('member_id', $m->id))->get();
        $sales = ShopAccess::can($m, 'cash.manage') ? Sale::where('shop_id', $s->id)->whereNull('cancelled_at')
            ->whereBetween('created_at', [$day->copy()->utc(), $day->copy()->addDay()->utc()])->sum('total_cents') : null;

        return response()->json(['data' => [
            'shop' => ShopView::full($s, $this->mp->available($s)) + ['booking_rules' => $s->bookingRules(), 'queue_enabled' => (bool) $s->queue_enabled,
                'municipality_id' => $s->municipality_id, 'suspended_reason' => $s->suspended_reason],
            'me' => ['member_id' => $m->id, 'role' => $m->role, 'role_label' => BbCatalog::ROLES[$m->role], 'name' => $m->display_name, 'perms' => ShopAccess::perms($m)],
            'missing' => $this->shops->readiness($s),
            'today' => ['appointments' => $aps->whereIn('status', ['confirmed', 'in_service', 'done', 'pending_payment'])->count(),
                'done' => $aps->where('status', 'done')->count(), 'no_show' => $aps->where('status', 'no_show')->count(),
                'next' => $aps->where('status', 'confirmed')->filter(fn ($a) => $a->starts_at->isFuture())->sortBy('starts_at')->first()?->starts_at->copy()->tz($tz)->format('H:i'),
                'queue_waiting' => QueueEntry::where('shop_id', $s->id)->where('day', $day->format('Y-m-d'))->where('status', 'waiting')->count(),
                'sales_cents' => $sales === null ? null : (int) $sales],
            'pending_reviews' => ShopAccess::can($m, 'reviews.reply') ? Review::where('shop_id', $s->id)->whereNull('reply')->where('hidden', false)->count() : null,
            'categories' => BbCatalog::SERVICE_CATEGORIES, 'roles' => BbCatalog::ROLES, 'methods' => Sale::METHODS,
            'payments' => ['platform_enabled' => $this->mp->checkoutEnabled(), 'connected' => PaymentAccount::where('shop_id', $s->id)->where('status', 'connected')->exists()],
        ]]);
    }

    // ------------------------------------------------------------------ vitrine

    public function update(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $d = $r->validate(['name' => ['sometimes', 'string', 'min:3', 'max:120'], 'about' => ['sometimes', 'nullable', 'string', 'max:1500'],
            'municipality_id' => ['sometimes', 'nullable', 'integer', 'exists:municipalities,id'], 'neighborhood' => ['sometimes', 'nullable', 'string', 'max:120'],
            'address' => ['sometimes', 'nullable', 'string', 'max:200'], 'lat' => ['sometimes', 'nullable', 'numeric', 'between:-90,90'], 'lng' => ['sometimes', 'nullable', 'numeric', 'between:-180,180'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:20'], 'instagram' => ['sometimes', 'nullable', 'string', 'max:60'],
            'google_maps_url' => ['sometimes', 'nullable', 'string', 'max:300'], 'hours' => ['sometimes', 'array'], 'booking' => ['sometimes', 'array'], 'queue_enabled' => ['sometimes', 'boolean']]);
        $this->shops->update($m->shop, $d, $r->user()->id);

        return $this->overview($r, $shop);
    }

    public function publish(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $s = $this->shops->publish($m->shop, $r->boolean('on'), $r->user()->id);

        return response()->json(['data' => ['status' => $s->status]]);
    }

    public function image(Request $r, int $shop, string $role): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        abort_unless(in_array($role, ['logo', 'capa'], true), 404);
        $r->validate(['photo' => ['required', 'file', 'image', 'max:12288']]);
        $s = $this->shops->setImage($m->shop, $role === 'logo' ? 'logo' : 'cover', $r->file('photo'));

        return response()->json(['data' => ['logo' => BbMedia::single($s->logo_path), 'cover' => BbMedia::single($s->cover_path)]]);
    }

    public function addPhoto(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $r->validate(['photo' => ['required', 'file', 'image', 'max:12288']]);
        $p = $this->shops->addPhoto($m->shop, $r->file('photo'));

        return response()->json(['data' => ['id' => $p->id, 'url' => BbMedia::url($p->path, $p->widths)]], 201);
    }

    public function deletePhoto(Request $r, int $shop, int $photo): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $this->shops->deletePhoto($m->shop, $photo);

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ equipe

    public function team(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop);
        $manage = ShopAccess::can($m, 'team.manage');
        $list = Member::with('user:id,name,email')->where('shop_id', $shop)->where('status', '!=', 'removed')->orderBy('position')->get();

        return response()->json(['data' => $list->map(fn (Member $x) => ['id' => $x->id, 'name' => $x->display_name, 'bio' => $x->bio, 'photo' => BbMedia::single($x->photo_path),
            'role' => $x->role, 'role_label' => BbCatalog::ROLES[$x->role] ?? $x->role, 'status' => $x->status, 'takes_bookings' => $x->takes_bookings,
            'schedule' => $x->schedule, 'email' => $manage ? ($x->user?->email ?? $x->invited_email) : null,
            'service_bp' => $manage || $x->id === $m->id ? $x->service_bp : null, 'product_bp' => $manage || $x->id === $m->id ? $x->product_bp : null])->values(),
            'meta' => ['can_manage' => $manage]]);
    }

    public function invite(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'team.manage');
        $d = $r->validate(['email' => ['required', 'email', 'max:190'], 'display_name' => ['required', 'string', 'max:80'], 'role' => ['required', 'in:manager,barber,reception'],
            'service_bp' => ['nullable', 'integer', 'between:0,10000'], 'product_bp' => ['nullable', 'integer', 'between:0,10000'], 'takes_bookings' => ['nullable', 'boolean']]);

        return response()->json(['data' => ['id' => $this->shops->invite($m->shop, $d, $r->user()->id)->id]], 201);
    }

    public function updateMember(Request $r, int $shop, int $member): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop);
        $self = $member === $m->id;
        if (! $self || $r->hasAny(['role', 'service_bp', 'product_bp', 'remove'])) {
            $m = $this->access->member($r->user(), $shop, 'team.manage');
        }
        $d = $r->validate(['display_name' => ['sometimes', 'string', 'max:80'], 'bio' => ['sometimes', 'nullable', 'string', 'max:400'], 'role' => ['sometimes', 'in:manager,barber,reception'],
            'service_bp' => ['sometimes', 'integer', 'between:0,10000'], 'product_bp' => ['sometimes', 'integer', 'between:0,10000'], 'takes_bookings' => ['sometimes', 'boolean'],
            'schedule' => ['sometimes', 'array'], 'remove' => ['sometimes', 'boolean']]);

        return response()->json(['data' => ['id' => $this->shops->updateMember($m->shop, $member, $d, $m)->id]]);
    }

    public function memberPhoto(Request $r, int $shop, int $member): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop);
        if ($member !== $m->id) {
            $m = $this->access->member($r->user(), $shop, 'team.manage');
        }
        $r->validate(['photo' => ['required', 'file', 'image', 'max:12288']]);

        return response()->json(['data' => ['photo' => BbMedia::single($this->shops->memberPhoto($m->shop, $member, $r->file('photo'))->photo_path)]]);
    }

    // ------------------------------------------------------------------ serviços e produtos

    public function services(Request $r, int $shop): JsonResponse
    {
        $this->access->member($r->user(), $shop);

        return response()->json(['data' => Service::where('shop_id', $shop)->orderBy('position')->orderBy('id')->get()]);
    }

    public function saveService(Request $r, int $shop, ?int $id = null): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $d = $r->validate(['name' => ['required', 'string', 'max:80'], 'description' => ['nullable', 'string', 'max:300'], 'category' => ['required', 'string', 'max:12'],
            'duration_min' => ['required', 'integer', 'between:5,600'], 'price_cents' => ['required', 'integer', 'min:0', 'max:10000000'], 'price_from' => ['nullable', 'boolean'],
            'commission_bp' => ['nullable', 'integer', 'between:0,10000'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->shops->saveService($m->shop, $d, $id)], $id ? 200 : 201);
    }

    public function products(Request $r, int $shop): JsonResponse
    {
        $this->access->member($r->user(), $shop);

        return response()->json(['data' => ShopProduct::where('shop_id', $shop)->orderBy('name')->get()]);
    }

    public function saveProduct(Request $r, int $shop, ?int $id = null): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $d = $r->validate(['name' => ['required', 'string', 'max:80'], 'price_cents' => ['required', 'integer', 'min:0', 'max:10000000'],
            'stock' => ['nullable', 'integer', 'min:-1000', 'max:100000'], 'active' => ['nullable', 'boolean']]);

        return response()->json(['data' => $this->shops->saveProduct($m->shop, $d, $id)], $id ? 200 : 201);
    }

    // ------------------------------------------------------------------ agenda

    public function agenda(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $date = $r->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? $this->today();

        return response()->json(['data' => $this->booking->agenda($m, $m->shop, $date)]);
    }

    public function staffAvailability(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $d = $r->validate(['service_ids' => ['required', 'array', 'min:1', 'max:4'], 'service_ids.*' => ['integer'], 'member_id' => ['nullable', 'integer'],
            'date' => ['required', 'date_format:Y-m-d']]);
        $memberId = ShopAccess::can($m, 'agenda.all') ? ($d['member_id'] ?? null) : $m->id;

        return response()->json(['data' => $this->booking->availability($m->shop, $d['service_ids'], $memberId, $d['date'], true)]);
    }

    public function staffBook(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $d = $r->validate(['service_ids' => ['required', 'array', 'min:1', 'max:4'], 'service_ids.*' => ['integer'], 'member_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'], 'time' => ['required', 'date_format:H:i'], 'customer_name' => ['required', 'string', 'max:80'],
            'customer_phone' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:300']]);
        $ap = $this->booking->bookByStaff($m, $m->shop, $d);

        return response()->json(['data' => BookingService::view($ap, $this->tz(), true)], 201);
    }

    public function setStatus(Request $r, int $shop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $d = $r->validate(['status' => ['required', 'in:in_service,done,no_show,cancelled'], 'reason' => ['nullable', 'string', 'max:200']]);
        $ap = Appointment::with('shop', 'items')->where('shop_id', $shop)->findOrFail($id);

        return response()->json(['data' => BookingService::view($this->booking->setStatus($m, $ap, $d['status'], $d['reason'] ?? null), $this->tz(), true)]);
    }

    public function block(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $d = $r->validate(['member_id' => ['nullable', 'integer'], 'starts_at' => ['required', 'date'], 'ends_at' => ['required', 'date'], 'reason' => ['nullable', 'string', 'max:120']]);
        if (empty($d['member_id']) && ! ShopAccess::can($m, 'agenda.all')) {
            $d['member_id'] = $m->id;
        }

        return response()->json(['data' => ['id' => $this->shops->block($m->shop, $d, $m)->id]], 201);
    }

    public function unblock(Request $r, int $shop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'agenda.own');
        $b = Block::where('shop_id', $shop)->findOrFail($id);
        if (! ShopAccess::can($m, 'agenda.all') && $b->member_id !== $m->id) {
            abort(403);
        }
        $b->delete();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ fila

    public function queueBoard(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'queue.manage');
        $b = $this->queue->board($m->shop);
        $tz = $this->tz();

        return response()->json(['data' => ['open' => $b['open'], 'enabled' => (bool) $m->shop->queue_enabled,
            'entries' => $b['entries']->map(fn (QueueEntry $e) => ['id' => $e->id, 'number' => $e->number, 'name' => $e->customer_name, 'status' => $e->status,
                'service' => $e->service?->name, 'service_id' => $e->service_id, 'member_id' => $e->member_id, 'preferred_member_id' => $e->preferred_member_id,
                'eta_min' => $b['eta'][$e->id] ?? null, 'since' => $e->created_at->copy()->tz($tz)->format('H:i'), 'has_account' => (bool) $e->customer_user_id])->values(),
            'members' => $b['members']->map(fn ($x) => ['id' => $x->id, 'name' => $x->display_name])->values()]]);
    }

    public function queueOpen(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'queue.manage');

        return response()->json(['data' => ['open' => $this->queue->setOpen($m->shop, $r->boolean('open'))->queue_open]]);
    }

    public function queueAdd(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'queue.manage');
        $d = $r->validate(['name' => ['required', 'string', 'max:60'], 'service_id' => ['nullable', 'integer'], 'member_id' => ['nullable', 'integer']]);
        $e = $this->queue->join($m->shop, $r->user(), $d, true);

        return response()->json(['data' => ['id' => $e->id, 'number' => $e->number, 'token' => $e->token]], 201);
    }

    public function queueAct(Request $r, int $shop, int $id, string $action): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'queue.manage');
        $e = $this->queue->act($m, $m->shop, $id, $action, $r->integer('member_id') ?: null);

        return response()->json(['data' => ['id' => $e->id, 'status' => $e->status]]);
    }

    // ------------------------------------------------------------------ caixa

    public function cashDay(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'cash.sell');
        $date = $r->validate(['date' => ['nullable', 'date_format:Y-m-d']])['date'] ?? $this->today();
        $sum = $this->cash->day($m->shop, $date);
        $tz = $this->tz();
        $manage = ShopAccess::can($m, 'cash.manage');
        $sales = $sum['sales'];
        if (! $manage) {   // quem só vende vê as próprias vendas
            $sales = $sales->filter(fn (Sale $s) => $s->created_by === $r->user()->id || $s->items->contains('member_id', $m->id));
        }

        return response()->json(['data' => ['date' => $date, 'sales' => $sales->map(fn (Sale $s) => CashService::saleView($s, $tz))->values(),
            'by_method' => $manage ? $sum['by_method'] : null, 'total_cents' => $manage ? $sum['total_cents'] : null, 'expected_cash_cents' => $manage ? $sum['expected_cash_cents'] : null,
            'count' => $manage ? $sum['count'] : $sales->whereNull('cancelled_at')->count(), 'closing' => $sum['closing'], 'can_manage' => $manage,
            'catalog' => ['services' => Service::where('shop_id', $shop)->where('active', true)->orderBy('position')->get(['id', 'name', 'price_cents', 'duration_min']),
                'products' => ShopProduct::where('shop_id', $shop)->where('active', true)->orderBy('name')->get(['id', 'name', 'price_cents', 'stock']),
                'members' => Member::where('shop_id', $shop)->where('status', 'active')->orderBy('position')->get(['id', 'display_name'])],
            'open_appointments' => Appointment::with('items', 'customer:id,name')->where('shop_id', $shop)->whereIn('status', ['confirmed', 'in_service', 'done'])
                ->whereBetween('starts_at', [Carbon::createFromFormat('Y-m-d', $date, $tz)->startOfDay()->utc(), Carbon::createFromFormat('Y-m-d', $date, $tz)->endOfDay()->utc()])
                ->whereDoesntHave('sales', fn ($q) => $q->whereNull('cancelled_at'))->orderBy('starts_at')->get()->map(fn ($a) => BookingService::view($a, $tz, true))->values()]]);
    }

    public function sell(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'cash.sell');
        $d = $r->validate(['items' => ['required', 'array', 'min:1', 'max:20'], 'items.*.kind' => ['required', 'in:service,product'], 'items.*.service_id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer'], 'items.*.name' => ['nullable', 'string', 'max:80'], 'items.*.unit_cents' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'items.*.qty' => ['nullable', 'integer', 'between:1,50'], 'items.*.member_id' => ['nullable', 'integer'], 'method' => ['required', 'string'],
            'discount_cents' => ['nullable', 'integer', 'min:0'], 'coupon' => ['nullable', 'string', 'max:20'], 'appointment_id' => ['nullable', 'integer'],
            'queue_entry_id' => ['nullable', 'integer'], 'customer_name' => ['nullable', 'string', 'max:80']]);

        return response()->json(['data' => CashService::saleView($this->cash->sell($m, $m->shop, $d), $this->tz())], 201);
    }

    public function cancelSale(Request $r, int $shop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'cash.manage');
        $d = $r->validate(['reason' => ['required', 'string', 'min:3', 'max:200']]);

        return response()->json(['data' => CashService::saleView($this->cash->cancel($m, $m->shop, $id, $d['reason'])->load('items'), $this->tz())]);
    }

    public function closeDay(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'cash.manage');
        $d = $r->validate(['date' => ['required', 'date_format:Y-m-d'], 'counted_cash_cents' => ['required', 'integer', 'min:0'], 'notes' => ['nullable', 'string', 'max:300']]);

        return response()->json(['data' => $this->cash->close($m, $m->shop, $d['date'], $d['counted_cash_cents'], $d['notes'] ?? null)], 201);
    }

    public function commissions(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'cash.sell');
        $d = $r->validate(['from' => ['required', 'date_format:Y-m-d'], 'to' => ['required', 'date_format:Y-m-d']]);

        return response()->json(['data' => $this->cash->commissions($m, $m->shop, $d['from'], $d['to'])]);
    }

    // ------------------------------------------------------------------ clientes e campanhas

    public function clients(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'clients.view');
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'offers' => ['nullable', 'boolean'], 'inactive_days' => ['nullable', 'integer', 'between:7,365']]);

        return response()->json(['data' => $this->crm->clients($m->shop, $f)]);
    }

    public function campaigns(Request $r, int $shop): JsonResponse
    {
        $this->access->member($r->user(), $shop, 'campaigns.manage');
        $list = Campaign::where('shop_id', $shop)->orderByDesc('id')->limit(50)->get();
        $coupons = Coupon::whereIn('id', $list->pluck('coupon_id')->filter())->get()->keyBy('id');
        $products = StoreProduct::whereIn('id', $list->pluck('store_product_id')->filter())->get()->keyBy('id');
        $uses = DB::table('bb_coupon_uses')->whereIn('coupon_id', $coupons->keys())->selectRaw('coupon_id, count(*) as n')->groupBy('coupon_id')->pluck('n', 'coupon_id');

        return response()->json(['data' => $list->map(fn (Campaign $c) => ['id' => $c->id, 'title' => $c->title, 'message' => $c->message, 'kind' => $c->kind, 'audience' => $c->audience,
            'status' => $c->status, 'recipients' => $c->recipients, 'sent_at' => $c->sent_at?->toIso8601String(),
            'coupon' => $c->coupon_id && isset($coupons[$c->coupon_id]) ? ['code' => $coupons[$c->coupon_id]->code, 'kind' => $coupons[$c->coupon_id]->kind,
                'value' => $coupons[$c->coupon_id]->value, 'min_cents' => $coupons[$c->coupon_id]->min_cents, 'max_uses' => $coupons[$c->coupon_id]->max_uses,
                'ends_at' => $coupons[$c->coupon_id]->ends_at?->toIso8601String(), 'uses' => (int) ($uses[$c->coupon_id] ?? 0)] : null,
            'product' => $c->store_product_id && isset($products[$c->store_product_id]) ? ShopView::product($products[$c->store_product_id]) : null])->values(),
            'meta' => ['limit_per_month' => (int) config('onibus.barbearia.campaigns_per_month', 4),
                'sent_last_30' => Campaign::where('shop_id', $shop)->where('status', 'sent')->where('sent_at', '>=', now()->subDays(30))->count()]]);
    }

    public function audiencePreview(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'campaigns.manage');
        $d = $r->validate(['type' => ['required', 'in:all,inactive,service'], 'days' => ['nullable', 'integer'], 'service_id' => ['nullable', 'integer']]);

        return response()->json(['data' => ['count' => count($this->crm->audience($m->shop, $d))]]);
    }

    public function saveCampaign(Request $r, int $shop, ?int $id = null): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'campaigns.manage');
        $d = $r->validate(['title' => ['required', 'string', 'max:80'], 'message' => ['required', 'string', 'max:500'], 'kind' => ['required', 'in:discount,product,news'],
            'audience' => ['required', 'array'], 'audience.type' => ['required', 'in:all,inactive,service'], 'audience.days' => ['nullable', 'integer'],
            'audience.service_id' => ['nullable', 'integer'], 'store_product_id' => ['nullable', 'integer'], 'coupon' => ['nullable', 'array'],
            'coupon.code' => ['nullable', 'string', 'max:20'], 'coupon.kind' => ['nullable', 'in:percent,fixed'], 'coupon.value' => ['nullable', 'integer', 'min:1'],
            'coupon.min_cents' => ['nullable', 'integer', 'min:0'], 'coupon.max_uses' => ['nullable', 'integer', 'min:1'], 'coupon.ends_at' => ['nullable', 'date']]);

        return response()->json(['data' => ['id' => $this->crm->saveCampaign($m->shop, $d, $r->user()->id, $id)->id]], $id ? 200 : 201);
    }

    public function sendCampaign(Request $r, int $shop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'campaigns.manage');
        $c = $this->crm->send($m->shop, $id, $r->user()->id);

        return response()->json(['data' => ['status' => $c->status, 'recipients' => $c->recipients]]);
    }

    // ------------------------------------------------------------------ avaliações, feed e pagamentos

    public function reviews(Request $r, int $shop): JsonResponse
    {
        $this->access->member($r->user(), $shop);
        $list = Review::with('user:id,name,avatar_url')->where('shop_id', $shop)->orderByDesc('id')->limit(100)->get();
        $names = Member::where('shop_id', $shop)->pluck('display_name', 'id');

        return response()->json(['data' => $list->map(fn (Review $x) => ShopView::review($x) + ['hidden' => $x->hidden, 'barber' => $names[$x->member_id] ?? null])->values()]);
    }

    public function reply(Request $r, int $shop, int $id): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'reviews.reply');
        $d = $r->validate(['reply' => ['required', 'string', 'min:2', 'max:800']]);

        return response()->json(['data' => ShopView::review($this->social->reply($m->shop, $id, $d['reply'])->load('user'))]);
    }

    public function untag(Request $r, int $shop, int $post): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'shop.edit');
        $this->social->untag($m->shop, $post, $r->user()->id);

        return response()->json(['ok' => true]);
    }

    public function connectPayments(Request $r, int $shop): JsonResponse
    {
        $m = $this->access->member($r->user(), $shop, 'payments.connect');

        return response()->json(['data' => ['url' => $this->mp->authorizeUrl($m->shop, $r->user()->id)]]);
    }

    public function posts(Request $r, int $shop): JsonResponse
    {
        $this->access->member($r->user(), $shop);

        return response()->json(['data' => Post::with('user:id,name,avatar_url', 'shop:id,name,slug', 'member:id,display_name')->where('shop_id', $shop)
            ->where('status', 'published')->orderByDesc('id')->limit(60)->get()->map(fn ($p) => SocialService::postView($p, $r->user(), false))->values()]);
    }
}
