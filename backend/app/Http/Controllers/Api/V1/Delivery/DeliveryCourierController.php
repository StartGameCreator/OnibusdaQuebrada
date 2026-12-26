<?php

namespace App\Http\Controllers\Api\V1\Delivery;

use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\DeliveryOffer;
use App\Domains\Delivery\Models\StoreCourier;
use App\Domains\Delivery\Services\CourierService;
use App\Domains\Delivery\Services\DispatchService;
use App\Domains\Delivery\Services\DlAccess;
use App\Domains\Delivery\Services\DlView;
use App\Domains\Delivery\Support\DlCatalog;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Área do entregador, pensada para o celular. Sem publicidade nem conversa enquanto há entrega em andamento. */
class DeliveryCourierController extends Controller
{
    private const WITH = ['order.store.municipality', 'order.items'];

    public function __construct(private readonly DlAccess $access, private readonly CourierService $couriers, private readonly DispatchService $dispatch) {}

    /** GET /delivery/entregador — cadastro, convites, ofertas abertas, entregas na mão e ganhos. */
    public function show(Request $r): JsonResponse
    {
        $c = Courier::with('docs')->where('user_id', $r->user()->id)->first();
        if (! $c) {
            return response()->json(['data' => null]);
        }

        return response()->json(['data' => ['courier' => DlView::courier($c, $this->couriers->missingDocs($c), $this->couriers->canWork($c)),
            'links' => StoreCourier::with('store:id,name')->where('courier_id', $c->id)->get()->filter(fn ($x) => $x->store)->map(fn ($x) => ['id' => $x->id, 'store' => $x->store->name, 'status' => $x->status, 'pay_cents' => $x->pay_cents])->values(),
            'offers' => DeliveryOffer::with(array_map(fn ($w) => "delivery.{$w}", self::WITH))->where('courier_id', $c->id)->where('status', 'open')->where('expires_at', '>', now())->orderBy('expires_at')->get()->map(fn ($o) => ['id' => $o->id, 'expires_at' => DlView::iso($o->expires_at), 'pickup_m' => $o->pickup_m, 'job' => DlView::courierJob($o->delivery)]),
            'jobs' => Delivery::with(self::WITH)->where('courier_id', $c->id)->whereIn('status', ['assigned', 'picked'])->orderBy('assigned_at')->get()->map(fn ($d) => DlView::courierJob($d)), 'summary' => $this->couriers->summary($c), 'owed' => $this->dispatch->owed('courier_id', $c->id)]]);
    }

    public function save(Request $r): JsonResponse
    {
        $d = $r->validate(['name' => ['required', 'string', 'min:2', 'max:80'], 'phone' => ['required', 'string', 'max:25'], 'cpf' => ['required', 'string', 'max:20'], 'vehicle' => ['required', Rule::in(array_keys(DlCatalog::VEHICLES))], 'vehicle_model' => ['nullable', 'string', 'max:60'], 'plate' => ['nullable', 'string', 'max:10'], 'pix_key' => ['nullable', 'string', 'max:120'],
            'municipality_id' => ['required', 'integer', 'exists:municipalities,id'], 'network' => ['required', 'boolean'], 'adult' => ['required', 'accepted']], ['adult.accepted' => 'Só quem tem 18 anos ou mais pode entregar.']);
        $this->couriers->save($r->user(), $d);

        return $this->show($r);
    }

    public function doc(Request $r, string $kind): JsonResponse
    {
        $r->validate(['file' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:12288']]);
        $this->couriers->doc($this->access->courier($r->user()), $kind, $r->file('file'));

        return $this->show($r);
    }

    public function submit(Request $r): JsonResponse
    {
        $this->couriers->submit($this->access->courier($r->user()));

        return $this->show($r);
    }

    public function online(Request $r): JsonResponse
    {
        $d = $r->validate(['on' => ['required', 'boolean'], 'lat' => ['nullable', 'numeric', 'between:-34,6'], 'lng' => ['nullable', 'numeric', 'between:-75,-28']]);
        $this->couriers->online($this->access->courier($r->user()), $d['on'], isset($d['lat']) ? (float) $d['lat'] : null, isset($d['lng']) ? (float) $d['lng'] : null);

        return $this->show($r);
    }

    public function position(Request $r): JsonResponse
    {
        $d = $r->validate(['lat' => ['required', 'numeric', 'between:-34,6'], 'lng' => ['required', 'numeric', 'between:-75,-28']]);
        $this->couriers->position($this->access->courier($r->user()), (float) $d['lat'], (float) $d['lng']);

        return response()->json(['ok' => true]);
    }

    public function answerLink(Request $r, int $id): JsonResponse
    {
        $this->couriers->answer($this->access->courier($r->user()), $id, $r->validate(['accept' => ['required', 'boolean']])['accept']);

        return $this->show($r);
    }

    public function answerOffer(Request $r, int $id): JsonResponse
    {
        $c = $this->access->courier($r->user(), true);
        $r->validate(['accept' => ['required', 'boolean']])['accept'] ? $this->dispatch->accept($c, $id) : $this->dispatch->refuse($c, $id);

        return $this->show($r);
    }

    public function pickup(Request $r, int $id): JsonResponse
    {
        $this->dispatch->pickup($this->access->courier($r->user()), $id);

        return $this->show($r);
    }

    public function release(Request $r, int $id): JsonResponse
    {
        $this->dispatch->release($this->access->courier($r->user()), $id, $r->validate(['reason' => ['nullable', 'string', 'max:200']])['reason'] ?? null);

        return $this->show($r);
    }

    public function finish(Request $r, int $id): JsonResponse
    {
        $this->dispatch->finish($this->access->courier($r->user()), $id, $r->validate(['code' => ['required', 'string', 'max:10']], ['code.*' => 'Peça o código que aparece no pedido do cliente.'])['code']);

        return $this->show($r);
    }

    public function confirmPay(Request $r, int $store): JsonResponse
    {
        $this->dispatch->confirmPay($this->access->courier($r->user()), $store);

        return $this->show($r);
    }

    public function history(Request $r): JsonResponse
    {
        $p = Delivery::with(self::WITH)->where('courier_id', $this->access->courier($r->user())->id)->whereIn('status', ['done', 'cancelled'])->orderByDesc('id')->paginate(30);

        return response()->json(['data' => collect($p->items())->map(fn ($d) => DlView::courierJob($d)), 'meta' => ['total' => $p->total(), 'page' => $p->currentPage(), 'last' => $p->lastPage()]]);
    }
}
