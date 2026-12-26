<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\StoreCourier;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Services\CourierService;
use App\Domains\Delivery\Services\DispatchService;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Services\OrderService;
use App\Domains\Delivery\Services\PaymentService;
use App\Domains\Delivery\Services\TicketService;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Tracking\Exceptions\TrackingException;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Balcão da loja: pedidos, entregas, entregadores próprios e atendimento. */
class DeliveryOrdersController extends Controller
{
    private const WITH = ['items', 'delivery.courier'];

    public function __construct(private readonly DlAccess $access, private readonly OrderService $orders, private readonly DispatchService $dispatch) {}

    private function order(Store $s, int $id): Order
    {
        // Sem pagamento confirmado o pedido ainda não é da loja
        return Order::with([...self::WITH, 'events'])->where('store_id', $s->id)->whereNotNull('received_at')->findOrFail($id);
    }

    private function out(Request $r, Store $s, int $id): JsonResponse
    {
        return response()->json(['data' => DlView::storeOrder($this->order($s, $id), DlAccess::storePerms($r->user(), $s), true)]);
    }

    /** GET /delivery/painel/{id}/pedidos?filtro=abertos|historico */
    public function index(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|kitchen|dispatch');
        $perms = DlAccess::storePerms($r->user(), $s);
        $f = $r->validate(['filtro' => ['nullable', 'in:abertos,historico'], 'status' => ['nullable', Rule::in(array_keys(OrderFlow::LABELS))], 'q' => ['nullable', 'string', 'max:20'], 'page' => ['nullable', 'integer', 'min:1']]);
        $q = Order::with(self::WITH)->where('store_id', $s->id)->whereNotNull('received_at');
        if (($f['filtro'] ?? 'abertos') === 'abertos') {
            return response()->json(['data' => $q->whereIn('status', [...OrderFlow::OPEN, 'refund_requested'])->orderBy('received_at')->limit(300)->get()->map(fn ($o) => DlView::storeOrder($o, $perms)), 'meta' => ['at' => now()->toIso8601String()]]);
        }
        $this->access->store($r->user(), $store, 'orders');
        $p = $q->when($f['status'] ?? null, fn ($x, $v) => $x->where('status', $v))->when($f['q'] ?? null, fn ($x, $v) => $x->where('code', 'like', '%'.addcslashes(strtoupper(trim($v)), '%_').'%'))->orderByDesc('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($o) => DlView::storeOrder($o, $perms)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }

    public function show(Request $r, int $store, int $id): JsonResponse
    {
        return $this->out($r, $this->access->store($r->user(), $store, 'orders|kitchen|dispatch'), $id);
    }

    public function accept(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders');
        $min = (int) $r->validate(['prep_minutes' => ['required', 'integer', 'between:1,600']], ['prep_minutes.*' => 'Informe em quantos minutos o pedido fica pronto.'])['prep_minutes'];
        $this->orders->move($this->order($s, $id), 'accepted', 'store', $r->user()->id, "Preparo: {$min} min", ['prep_minutes' => $min]);

        return $this->out($r, $s, $id);
    }

    public function cancel(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders');
        $reason = $r->validate(['reason' => ['required', 'string', 'min:3', 'max:300']], ['reason.*' => 'Escreva o motivo: o cliente vê este texto.'])['reason'];
        $this->orders->move($this->order($s, $id), 'cancelled', 'store', $r->user()->id, DlCatalog::clean($reason, 300));

        return $this->out($r, $s, $id);
    }

    public function prepare(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|kitchen');
        $this->orders->move($this->order($s, $id), 'preparing', 'store', $r->user()->id);

        return $this->out($r, $s, $id);
    }

    public function ready(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|kitchen');
        $this->dispatch->ready($this->order($s, $id), $r->user()->id);

        return $this->out($r, $s, $id);
    }

    public function assign(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|dispatch');
        $this->dispatch->assign($s, $this->order($s, $id), (int) $r->validate(['courier_id' => ['required', 'integer']])['courier_id'], $r->user()->id);

        return $this->out($r, $s, $id);
    }

    public function external(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|dispatch');
        $d = $r->validate(['operator' => ['required', 'string', 'max:60'], 'tracking_url' => ['nullable', 'string', 'max:400']]);
        $this->dispatch->external($this->order($s, $id), $d['operator'], $d['tracking_url'] ?? null, $r->user()->id);

        return $this->out($r, $s, $id);
    }

    public function network(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|dispatch');
        $this->dispatch->search($this->order($s, $id));

        return $this->out($r, $s, $id);
    }

    /** Saiu para entrega pela própria loja ou por serviço de fora. */
    public function send(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|dispatch');
        $o = $this->order($s, $id);
        if ($o->delivery?->mode === 'network') {
            throw new TrackingException('network_delivery', 'Quem confirma a retirada é o entregador da rede.', 409);
        }
        $this->orders->move($o, 'on_the_way', 'store', $r->user()->id);

        return $this->out($r, $s, $id);
    }

    /** Conclui com o código do cliente; sem código, só com motivo escrito, que fica no histórico. */
    public function finish(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders|dispatch');
        $d = $r->validate(['code' => ['nullable', 'required_without:reason', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'min:5', 'max:200']], ['code.required_without' => 'Peça o código do pedido ao cliente ou explique por que concluir sem ele.']);
        $o = $this->order($s, $id);
        if ($o->status === 'refund_requested') {
            throw new TrackingException('invalid_status', 'Responda o reembolso na tela do pedido.', 409);
        }
        $code = trim((string) ($d['code'] ?? ''));
        $code !== '' && $this->orders->checkCode($o, $code);
        $this->orders->move($o, 'delivered', 'store', $r->user()->id, $code !== '' ? 'Código conferido' : 'Sem código: '.DlCatalog::clean($d['reason'], 200));

        return $this->out($r, $s, $id);
    }

    /** POST /delivery/painel/{id}/pedidos/{pedido}/reembolso — devolve pela conta da loja, ou recusa com motivo. */
    public function refund(Request $r, int $store, int $id, PaymentService $payments, TicketService $tickets): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'payments');
        $d = $r->validate(['accept' => ['required', 'boolean'], 'reason' => ['required', 'string', 'min:3', 'max:200']]);
        $o = $this->order($s, $id);
        $reason = DlCatalog::clean($d['reason'], 200);
        if (! $d['accept']) {
            if ($o->status !== 'refund_requested' || ! $o->delivered_at) {
                throw new TrackingException('invalid_status', 'Pedido cancelado precisa ser devolvido.', 409);
            }
            $this->orders->move($o, 'delivered', 'store', $r->user()->id, "Reembolso recusado: {$reason}");
            $t = Ticket::where('order_id', $o->id)->where('status', '!=', 'closed')->first();
            $t && $tickets->say($t, 'store', $r->user(), "Reembolso recusado: {$reason}");

            return $this->out($r, $s, $id);
        }
        if ($o->status !== 'refund_requested') {
            $o = $this->orders->move($o, 'refund_requested', 'store', $r->user()->id, $reason);
        }
        if (! $payments->refund($o, $reason)) {
            $err = $o->payments()->latest('id')->value('last_error');
            throw new TrackingException('refund_failed', $err ? "A devolução ainda não saiu: {$err} O sistema tenta de novo sozinho." : 'O Mercado Pago ainda está processando a devolução.', 502);
        }

        return $this->out($r, $s, $id);
    }

    // ------------------------------------------------------------------ entregadores da loja

    public function couriers(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'couriers|dispatch|orders');
        $money = in_array('couriers', DlAccess::storePerms($r->user(), $s), true);

        return response()->json(['data' => ['rows' => StoreCourier::with('courier')->where('store_id', $s->id)->orderBy('id')->get()->map(fn ($x) => ['id' => $x->id, 'courier_id' => $x->courier_id, 'name' => $x->courier->name, 'vehicle' => DlCatalog::VEHICLES[$x->courier->vehicle], 'status' => $x->status, 'online' => $x->courier->online, 'rating' => DlView::stars($x->courier->rating_avg)]
            + ($money ? ['pay_cents' => $x->pay_cents, 'pix_key' => $x->status === 'active' ? $x->courier->pix_key : null] : [])), 'owed' => $money ? $this->dispatch->owed('store_id', $s->id) : []]]);
    }

    public function linkCourier(Request $r, int $store, CourierService $couriers): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'couriers');
        $d = $r->validate(['code' => ['required', 'string', 'max:20'], 'pay_cents' => ['required', 'integer', 'between:0,100000']]);
        $couriers->link($s, $d['code'], $d['pay_cents'], $r->user()->id);

        return $this->couriers($r, $store)->setStatusCode(201);
    }

    public function payCourier(Request $r, int $store, int $id): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'couriers');
        $this->dispatch->paid($s, $id);

        return $this->couriers($r, $store);
    }

    public function unlinkCourier(Request $r, int $store, int $id, CourierService $couriers): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'couriers');
        $couriers->unlink(StoreCourier::where('store_id', $s->id)->findOrFail($id));

        return $this->couriers($r, $store);
    }

    // ------------------------------------------------------------------ atendimento

    public function tickets(Request $r, int $store): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders');

        return response()->json(['data' => Ticket::with(['messages', 'order:id,code', 'store:id,name'])->where('store_id', $s->id)->orderByRaw("CASE status WHEN 'open' THEN 0 WHEN 'answered' THEN 1 ELSE 2 END")->orderByDesc('updated_at')->limit(100)->get()->map(fn ($t) => DlView::ticket($t, true) + ['order_id' => $t->order_id])]);
    }

    public function answerTicket(Request $r, int $store, int $id, TicketService $tickets): JsonResponse
    {
        $s = $this->access->store($r->user(), $store, 'orders');
        $d = $r->validate(['body' => ['nullable', 'string', 'max:1500'], 'close' => ['nullable', 'boolean']]);
        $t = Ticket::with('order')->where('store_id', $s->id)->findOrFail($id);
        empty($d['body']) || $tickets->say($t, 'store', $r->user(), $d['body']);
        empty($d['close']) || $tickets->close($t);

        return $this->tickets($r, $store);
    }
}
