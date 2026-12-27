<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Delivery\Models\Address;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Favorite;
use App\Domains\Delivery\Models\LoyaltyEntry;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Notice;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Push;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\OrderService;
use App\Domains\Delivery\Services\PaymentService;
use App\Domains\Delivery\Services\ReviewService;
use App\Domains\Delivery\Services\TicketService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Conta do cliente: endereços, pedidos, pagamento, avaliação, favoritos, pontos e avisos. */
class DeliveryAccountController extends Controller
{
    private const ORDER_WITH = ['store.municipality:id,name,uf', 'items', 'events', 'payments', 'delivery.courier', 'review'];

    /** GET /delivery/minha-conta — o que a pessoa pode abrir. */
    public function me(Request $r): JsonResponse
    {
        $u = $r->user();
        $points = LoyaltyEntry::where('user_id', $u->id)->selectRaw('store_id, SUM(points) AS n')->groupBy('store_id')->pluck('n', 'store_id')->filter(fn ($n) => $n > 0);
        $stores = Store::whereIn('id', $points->keys())->get()->keyBy('id');
        $c = Courier::where('user_id', $u->id)->first();

        return response()->json(['data' => ['user' => $u->only('id', 'name', 'email'), 'stores' => Member::where('user_id', $u->id)->where('status', 'active')->whereHas('store')->count(), 'invites' => Member::where('status', 'invited')->where('invited_email', mb_strtolower((string) $u->email))->whereHas('store')->count(),
            'courier' => $c?->only('id', 'status', 'online'), 'staff' => DlAccess::perms($u) !== [], 'unread' => Notice::where('user_id', $u->id)->where('channel', 'internal')->whereNull('read_at')->count(), 'phone' => Order::where('user_id', $u->id)->latest('id')->first()?->customer_phone,
            'loyalty' => $stores->map(fn ($s) => ['store' => $s->only('slug', 'name'), 'points' => (int) $points[$s->id], 'rule' => ! empty($s->loyalty['enabled']) ? array_diff_key($s->loyalty, ['enabled' => 1]) : null])->values()]]);
    }

    // ------------------------------------------------------------------ endereços

    public function addresses(Request $r): JsonResponse
    {
        return response()->json(['data' => Address::with('municipality:id,name,uf')->where('user_id', $r->user()->id)->orderByDesc('is_main')->orderByDesc('id')->get()->map(fn (Address $a) => ['id' => $a->id, 'is_main' => $a->is_main, 'municipality_id' => $a->municipality_id] + $a->snapshot())]);
    }

    public function saveAddress(Request $r, ?int $id = null): JsonResponse
    {
        $u = $r->user();
        $d = $r->validate(['label' => ['nullable', 'string', 'max:40'], 'street' => ['required', 'string', 'min:2', 'max:200'], 'number' => ['required', 'string', 'max:20'], 'complement' => ['nullable', 'string', 'max:100'], 'reference' => ['nullable', 'string', 'max:160'], 'neighborhood' => ['required', 'string', 'min:2', 'max:120'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'zip' => ['nullable', 'regex:/^\d{5}-?\d{3}$/'], 'lat' => ['required', 'numeric', 'between:-34,6'], 'lng' => ['required', 'numeric', 'between:-75,-28'], 'is_main' => ['nullable', 'boolean']], ['lat.required' => 'Marque o lugar da entrega no mapa.']);
        if (! City::where('municipality_id', $d['municipality_id'])->where('active', true)->exists()) {
            throw new TrackingException('city_not_served', 'O Delivery Food ainda não atende esta cidade.', 422);
        }
        $a = $id ? Address::where('user_id', $u->id)->findOrFail($id) : new Address(['user_id' => $u->id]);
        if (! $id && Address::where('user_id', $u->id)->count() >= 15) {
            throw new TrackingException('too_many', 'Você pode guardar até 15 endereços.', 422);
        }
        foreach (['label' => 40, 'street' => 200, 'number' => 20, 'complement' => 100, 'reference' => 160, 'neighborhood' => 120] as $k => $max) {
            $a->{$k} = DlCatalog::clean($d[$k] ?? null, $max) ?? ($k === 'label' ? 'Casa' : ($k === 'number' ? 'S/N' : null));
        }
        $first = ! Address::where('user_id', $u->id)->where('id', '!=', $a->id ?? 0)->exists();
        $a->fill(['municipality_id' => $d['municipality_id'], 'zip' => ! empty($d['zip']) ? preg_replace('/\D/', '', $d['zip']) : null, 'point' => round((float) $d['lat'], 6).','.round((float) $d['lng'], 6), 'is_main' => $first || ! empty($d['is_main'])])->save();
        $a->is_main && Address::where('user_id', $u->id)->where('id', '!=', $a->id)->update(['is_main' => false]);

        return response()->json(['data' => ['id' => $a->id]], $id ? 200 : 201);
    }

    public function deleteAddress(Request $r, int $id): JsonResponse
    {
        Address::where('user_id', $r->user()->id)->findOrFail($id)->delete();

        return response()->json(['ok' => true]);
    }

    // ------------------------------------------------------------------ pedidos

    private function order(Request $r, string $code): Order
    {
        return Order::with(self::ORDER_WITH)->where('user_id', $r->user()->id)->where('code', $code)->first() ?? throw new TrackingException('not_found', 'Pedido não encontrado na sua conta.', 404);
    }

    public function orders(Request $r): JsonResponse
    {
        $p = Order::with(['store', 'items', 'review'])->where('user_id', $r->user()->id)->orderByDesc('id')->paginate(15);

        return response()->json(['data' => collect($p->items())->map(fn ($o) => DlView::customerRow($o)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    public function show(Request $r, string $code): JsonResponse
    {
        return response()->json(['data' => DlView::customerOrder($this->order($r, $code))]);
    }

    /** POST /delivery/lojas/{slug}/pedidos */
    public function store(Request $r, string $slug, OrderService $orders): JsonResponse
    {
        $s = Store::live()->where('slug', $slug)->first() ?? throw new TrackingException('not_found', 'Loja não encontrada.', 404);
        $d = $r->validate(DeliveryController::cart() + ['request_key' => ['required', 'string', 'min:8', 'max:40'], 'pay_method' => ['required', Rule::in(array_keys(DlCatalog::PAY_METHODS))], 'phone' => ['required', 'string', 'max:25'], 'expected_total_cents' => ['required', 'integer', 'min:0'],
            'change_for_cents' => ['nullable', 'integer', 'between:0,10000000'], 'note' => ['nullable', 'string', 'max:400'], 'adult' => ['nullable', 'boolean']]);
        $o = $orders->create($r->user(), $s, $d);

        return response()->json(['data' => DlView::customerOrder($this->order($r, $o->code))], 201);
    }

    /** POST /delivery/pedidos/{code}/pagar — devolve o endereço do checkout na conta da loja. */
    public function pay(Request $r, string $code, PaymentService $payments): JsonResponse
    {
        return response()->json(['data' => ['url' => $payments->checkout($this->order($r, $code), $r->user()->email)->checkout_url]]);
    }

    /** POST /delivery/pedidos/{code}/conferir — voltou do checkout: pergunta ao Mercado Pago, sem confiar no endereço de retorno. */
    public function check(Request $r, string $code, PaymentService $payments): JsonResponse
    {
        $o = $this->order($r, $code);
        $p = Payment::where('order_id', $o->id)->whereNotNull('preference_id')->latest('id')->first();
        if ($p && in_array($p->status, ['created', 'pending', 'rejected'], true)) {
            $payments->check($p);
        }

        return $this->show($r, $code);
    }

    public function cancel(Request $r, string $code, OrderService $orders): JsonResponse
    {
        $d = $r->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $orders->move($this->order($r, $code), 'cancelled', 'customer', $r->user()->id, DlCatalog::clean($d['reason'] ?? null, 200) ?? 'Cancelado pelo cliente');

        return $this->show($r, $code);
    }

    /** Pedido de reembolso depois de entregue: a loja decide; a devolução sai pela conta dela. */
    public function refund(Request $r, string $code, OrderService $orders, TicketService $tickets): JsonResponse
    {
        $o = $this->order($r, $code);
        $reason = $r->validate(['reason' => ['required', 'string', 'min:5', 'max:300']], ['reason.*' => 'Conte o que aconteceu, para a loja analisar.'])['reason'];
        if (! $o->delivered_at?->gt(now()->subDays(DlSettings::int('refund_days')))) {
            throw new TrackingException('refund_late', 'O prazo para pedir reembolso por aqui acabou. Fale com a loja.', 409);
        }
        $orders->move($o, 'refund_requested', 'customer', $r->user()->id, DlCatalog::clean($reason, 300));
        $tickets->open($r->user(), $o->refresh(), 'refund', $reason);

        return $this->show($r, $code);
    }

    /** GET /delivery/pedidos/{code}/repetir — itens que ainda existem, no formato da sacola, e o que saiu do cardápio. */
    public function repeat(Request $r, string $code): JsonResponse
    {
        $o = $this->order($r, $code);
        $products = Product::listed()->with('groups.options')->where('store_id', $o->store_id)->whereIn('id', $o->items->pluck('product_id')->filter())->get()->keyBy('id');
        $items = $gone = [];
        foreach ($o->items as $i) {
            $p = $products[$i->product_id] ?? null;
            if (! $p?->available()) {
                $gone[] = $i->name;

                continue;
            }
            $options = [];
            $ok = true;
            foreach ($i->options ?? [] as $x) {
                $opt = $p->groups->flatMap->options->first(fn ($y) => $y->id === ($x['id'] ?? 0) && $y->active);
                $opt ? $options[$opt->id] = $x['qty'] : $ok = false;
            }
            $ok ? $items[] = ['product_id' => $p->id, 'name' => $p->name, 'qty' => $i->qty, 'options' => (object) $options, 'note' => $i->note, 'labels' => array_map(fn ($x) => ($x['qty'] > 1 ? "{$x['qty']}× " : '').$x['name'], $i->options ?? []), 'unit_cents' => $i->unit_cents, 'photo' => DlView::img($p->photo_path)] : $gone[] = "{$i->name} (opções mudaram)";
        }

        return response()->json(['data' => ['store' => $o->store->only('slug', 'name'), 'live' => $o->store->status === 'approved' && ! $o->store->trashed(), 'items' => $items, 'gone' => $gone]]);
    }

    public function review(Request $r, string $code, ReviewService $reviews): JsonResponse
    {
        $d = $r->validate(['scores' => ['required', 'array'], 'scores.*' => ['integer', 'between:1,5'], 'courier' => ['nullable', 'array'], 'courier.*' => ['integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']]);
        $reviews->save($r->user(), $this->order($r, $code), array_map(intval(...), $d['scores']), $d['comment'] ?? null, isset($d['courier']) ? array_map(intval(...), $d['courier']) : null);

        return $this->show($r, $code);
    }

    // ------------------------------------------------------------------ atendimento

    public function ticket(Request $r, string $code): JsonResponse
    {
        $o = $this->order($r, $code);

        return response()->json(['data' => Ticket::with(['messages', 'order:id,code', 'store:id,name'])->where('order_id', $o->id)->where('user_id', $r->user()->id)->orderByDesc('id')->get()->map(fn ($t) => DlView::ticket($t, true))]);
    }

    public function say(Request $r, string $code, TicketService $tickets): JsonResponse
    {
        $d = $r->validate(['subject' => ['required', Rule::in(array_keys(DlCatalog::SUBJECTS))], 'body' => ['required', 'string', 'min:2', 'max:1500']]);
        $tickets->open($r->user(), $this->order($r, $code), $d['subject'], $d['body']);

        return $this->ticket($r, $code)->setStatusCode(201);
    }

    // ------------------------------------------------------------------ favoritos, denúncias e avisos

    public function favorites(Request $r): JsonResponse
    {
        $rows = Favorite::where('user_id', $r->user()->id)->orderByDesc('id')->get();
        $stores = Store::live()->with(DlView::CARD_WITH)->whereIn('id', $rows->pluck('store_id'))->get()->keyBy('id');
        $products = Product::listed()->with('groups.options')->whereIn('id', $rows->pluck('product_id')->filter())->get()->keyBy('id');

        return response()->json(['data' => ['stores' => $rows->whereNull('product_id')->filter(fn ($f) => isset($stores[$f->store_id]))->map(fn ($f) => DlView::card($stores[$f->store_id]))->values(),
            'products' => $rows->whereNotNull('product_id')->filter(fn ($f) => isset($products[$f->product_id], $stores[$f->store_id]))->map(fn ($f) => DlView::product($products[$f->product_id]) + ['store' => $stores[$f->store_id]->only('slug', 'name')])->values()]]);
    }

    /** PUT /delivery/favoritos — liga ou desliga. */
    public function favorite(Request $r): JsonResponse
    {
        $d = $r->validate(['store' => ['required', 'string', 'max:210'], 'product_id' => ['nullable', 'integer'], 'on' => ['required', 'boolean']]);
        $s = Store::live()->where('slug', $d['store'])->firstOrFail();
        $pid = ! empty($d['product_id']) ? Product::where('store_id', $s->id)->findOrFail($d['product_id'])->id : null;
        $k = ['user_id' => $r->user()->id, 'store_id' => $s->id, 'product_id' => $pid];
        if ($d['on']) {
            abort_if(Favorite::where('user_id', $r->user()->id)->count() >= 300, 422, 'Limite de favoritos atingido.');
            Favorite::firstOrCreate($k);
        } else {
            Favorite::where('user_id', $k['user_id'])->where('store_id', $s->id)->where('product_id', $pid)->delete();
        }

        return response()->json(['ok' => true]);
    }

    public function report(Request $r, string $slug, ReviewService $reviews): JsonResponse
    {
        $d = $r->validate(['target' => ['required', 'in:store,product,review'], 'target_id' => ['required', 'integer'], 'reason' => ['required', Rule::in(array_keys(DlCatalog::REPORT_REASONS))], 'note' => ['nullable', 'string', 'max:400']]);
        $reviews->report($r->user(), Store::where('slug', $slug)->firstOrFail(), $d['target'], $d['target_id'], $d['reason'], $d['note'] ?? null);

        return response()->json(['ok' => true], 201);
    }

    public function notices(Request $r): JsonResponse
    {
        $rows = Notice::where('user_id', $r->user()->id)->where('channel', 'internal')->orderByDesc('id')->limit(50)->get();

        return response()->json(['data' => $rows->map(fn ($n) => $n->only('id', 'area', 'event', 'title', 'body', 'link') + ['read' => $n->read_at !== null, 'at' => DlView::iso($n->created_at)])]);
    }

    public function readNotices(Request $r): JsonResponse
    {
        Notice::where('user_id', $r->user()->id)->where('channel', 'internal')->whereNull('read_at')->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    /** POST /delivery/avisos/aparelho — a pessoa ligou os avisos neste navegador. */
    public function subscribe(Request $r): JsonResponse
    {
        $d = $r->validate(['endpoint' => ['required', 'url:https', 'max:500'], 'keys.p256dh' => ['required', 'string', 'max:200'], 'keys.auth' => ['required', 'string', 'max:100']]);
        Push::updateOrCreate(['endpoint_hash' => hash('sha256', $d['endpoint'])], ['user_id' => $r->user()->id, 'endpoint' => $d['endpoint'], 'public_key' => $d['keys']['p256dh'], 'auth_token' => $d['keys']['auth']])->touch();

        return response()->json(['ok' => true], 201);
    }

    public function unsubscribe(Request $r): JsonResponse
    {
        Push::where('user_id', $r->user()->id)->where('endpoint_hash', hash('sha256', (string) $r->input('endpoint')))->delete();

        return response()->json(['ok' => true]);
    }
}
