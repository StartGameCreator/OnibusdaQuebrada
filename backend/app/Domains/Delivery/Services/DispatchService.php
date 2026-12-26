<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Engine\Freight;
use App\Domains\Delivery\Models\City;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\DeliveryOffer;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\OrderEvent;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\StoreCourier;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Geolocation\Support\Geo;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Support\Facades\DB;

/**
 * Quem leva o pedido: entregador da loja, rede do Delivery Food ou serviço chamado por fora. O status do pedido continua
 * mudando só pelo OrderService.
 */
class DispatchService
{
    public function __construct(private readonly OrderService $orders, private readonly DlNotifier $notifier) {}

    private function delivery(Order $o): Delivery
    {
        return Delivery::where('order_id', $o->id)->first() ?? throw new TrackingException('no_delivery', 'Este pedido é para retirada.', 422);
    }

    /** Pedido pronto na loja. Na rede, começa a chamar entregadores. */
    public function ready(Order $o, int $by): Order
    {
        $o = $this->orders->move($o, $o->kind === 'pickup' ? 'ready_pickup' : 'awaiting_courier', 'store', $by);
        if ($o->status === 'awaiting_courier' && $o->delivery_mode === 'network') {
            $this->search($o);
        }

        return $o;
    }

    // ------------------------------------------------------------------ rede da plataforma

    /** Chama a rede. O ganho sai da regra da cidade e aparece antes de o entregador aceitar. */
    public function search(Order $o): void
    {
        $d = $this->delivery($o);
        if ($o->status !== 'awaiting_courier' || ! in_array($d->status, ['waiting', 'searching'], true)) {
            throw new TrackingException('invalid_status', 'O pedido precisa estar pronto e sem entregador para chamar a rede.', 409);
        }
        $city = City::where('municipality_id', $o->store->municipality_id)->first();
        $pay = $city?->courier_network ? Freight::courierPay($city->courier_rule, (int) $o->distance_m) : null;
        if ($pay === null) {
            throw new TrackingException('network_off', 'Os entregadores do Delivery Food não atendem esta cidade. Use a entrega da loja.', 422);
        }
        $d->update(['mode' => 'network', 'status' => 'searching', 'pay_cents' => $pay, 'operator' => null, 'tracking_url' => null, 'search_started_at' => $d->search_started_at ?? now()]);
        $o->update(['delivery_mode' => 'network']);
        $this->offer($d);
    }

    /** Uma rodada de ofertas para os mais próximos que estão livres. Quem já recusou não é chamado de novo. */
    private function offer(Delivery $d): int
    {
        $s = $d->store;
        $radius = DlSettings::int('offer_radius_km');
        $box = $radius / 111;
        $busy = Delivery::whereIn('status', ['assigned', 'picked'])->whereNotNull('courier_id')->select('courier_id');
        $refused = DeliveryOffer::where('delivery_id', $d->id)->whereIn('status', ['refused', 'open'])->select('courier_id');
        $tried = DeliveryOffer::where('delivery_id', $d->id)->where('status', 'expired')->pluck('courier_id')->all();
        $near = Courier::where('status', 'approved')->where('network', true)->where('online', true)->where('seen_at', '>', now()->subSeconds(Courier::FRESH_SECONDS))
            ->whereBetween('lat', [$s->lat - $box, $s->lat + $box])->whereNotIn('id', $busy)->whereNotIn('id', $refused)->limit(300)->get()
            ->map(fn (Courier $c) => ['c' => $c, 'm' => (int) Geo::distanceMeters($s->lat, $s->lng, $c->lat, $c->lng)])->filter(fn ($x) => $x['m'] <= $radius * 1000)
            ->sortBy(fn ($x) => [in_array($x['c']->id, $tried, true) ? 1 : 0, $x['m']])->take(DlSettings::int('offer_batch'));
        foreach ($near as $x) {
            DeliveryOffer::updateOrCreate(['delivery_id' => $d->id, 'courier_id' => $x['c']->id], ['status' => 'open', 'pickup_m' => Freight::road($x['m']), 'expires_at' => now()->addSeconds(DlSettings::int('offer_seconds'))]);
            $this->notifier->send([$x['c']->user_id], 'courier', 'offer', 'Nova entrega', "{$s->name}: ".DlCatalog::brl((int) $d->pay_cents).'. Responda rápido.', '/entregador', $d->order);
            $this->notifier->live('dl.offer', ['delivery_id' => $d->id], [$x['c']->user_id]);
        }

        return $near->count();
    }

    /** O primeiro que aceita leva. */
    public function accept(Courier $c, int $offerId): Order
    {
        $d = DB::transaction(function () use ($c, $offerId) {
            $f = DeliveryOffer::where('courier_id', $c->id)->findOrFail($offerId);
            $d = Delivery::lockForUpdate()->findOrFail($f->delivery_id);
            $f->refresh();
            if ($f->status !== 'open' || $f->expires_at->isPast() || $d->status !== 'searching') {
                throw new TrackingException('offer_gone', 'Esta entrega já não está disponível.', 409);
            }
            // Trava o entregador: dois aceites ao mesmo tempo não viram duas entregas
            Courier::lockForUpdate()->find($c->id);
            if (Delivery::where('courier_id', $c->id)->whereIn('status', ['assigned', 'picked'])->exists()) {
                throw new TrackingException('courier_busy', 'Termine a entrega atual antes de aceitar outra.', 409);
            }
            $d->update(['courier_id' => $c->id, 'status' => 'assigned', 'assigned_at' => now()]);
            $f->update(['status' => 'accepted']);
            DeliveryOffer::where('delivery_id', $d->id)->where('status', 'open')->update(['status' => 'lost']);

            return $d;
        });
        $o = $this->orders->move($d->order, 'courier_assigned', 'courier', $c->user_id);
        $lost = Courier::whereIn('id', DeliveryOffer::where('delivery_id', $d->id)->where('status', 'lost')->select('courier_id'))->pluck('user_id')->all();
        $this->notifier->live('dl.offer', ['delivery_id' => $d->id], $lost);

        return $o;
    }

    public function refuse(Courier $c, int $offerId): void
    {
        $f = DeliveryOffer::where('courier_id', $c->id)->where('status', 'open')->findOrFail($offerId);
        $f->update(['status' => 'refused']);
        $d = $f->delivery;
        if ($d->status === 'searching' && ! DeliveryOffer::where('delivery_id', $d->id)->where('status', 'open')->exists()) {
            $this->offer($d);
        }
    }

    /** Rotina: vence as ofertas sem resposta e chama os próximos; tira do ar quem ficou sem sinal. */
    public function run(): void
    {
        DeliveryOffer::where('status', 'open')->where('expires_at', '<', now())->update(['status' => 'expired']);
        foreach (Delivery::with(['store', 'order'])->where('status', 'searching')->whereDoesntHave('offers', fn ($q) => $q->where('status', 'open'))->limit(200)->get() as $d) {
            $this->offer($d);
        }
        Courier::where('online', true)->where(fn ($q) => $q->whereNull('seen_at')->orWhere('seen_at', '<', now()->subMinutes(15)))->update(['online' => false, 'lat' => null, 'lng' => null]);
    }

    // ------------------------------------------------------------------ entrega da loja e serviço de fora

    /** Escolhe (ou troca) o entregador da própria loja. */
    public function assign(Store $s, Order $o, int $courierId, int $by): Order
    {
        $link = StoreCourier::with('courier')->where('store_id', $s->id)->where('courier_id', $courierId)->where('status', 'active')->first();
        if (! $link || $link->courier->status === 'blocked') {
            throw new TrackingException('invalid_courier', 'Este entregador não está ativo na sua loja.', 422);
        }
        $d = $this->delivery($o);
        $this->takeable($o, $d);
        $this->hand($o, $d, ['courier_id' => $link->courier_id, 'mode' => 'own', 'pay_cents' => $link->pay_cents ?: null, 'operator' => null, 'tracking_url' => null]);
        $o = $this->mark($o, $by, "Entregador: {$link->courier->name}");
        $this->notifier->send([$link->courier->user_id], 'courier', 'assigned', 'Entrega para você', "{$s->name}: pedido {$o->code}.", '/entregador', $o);

        return $o;
    }

    /** A loja chamou um serviço de entrega por fora (não há integração): registra o nome e o link de rastreio. */
    public function external(Order $o, string $operator, ?string $url, int $by): Order
    {
        $name = DlCatalog::clean($operator, 60) ?? throw new TrackingException('invalid_operator', 'Informe o nome do serviço de entrega.', 422);
        $url = trim((string) $url) ?: null;
        if ($url) {
            $host = strtolower((string) parse_url($url, PHP_URL_HOST));
            $ok = str_starts_with($url, 'https://') && array_filter(DlCatalog::TRACKING_HOSTS, fn ($h) => $host === $h || str_ends_with($host, ".{$h}"));
            if (! $ok || strlen($url) > 400) {
                throw new TrackingException('invalid_tracking', 'O link de rastreio precisa ser do site oficial do serviço de entrega.', 422);
            }
        }
        $d = $this->delivery($o);
        $this->takeable($o, $d);
        $this->hand($o, $d, ['courier_id' => null, 'mode' => 'external', 'pay_cents' => null, 'operator' => $name, 'tracking_url' => $url]);

        return $this->mark($o, $by, "Entrega por {$name}");
    }

    private function takeable(Order $o, Delivery $d): void
    {
        if (! in_array($o->status, ['preparing', 'awaiting_courier', 'courier_assigned'], true) || in_array($d->status, ['picked', 'done', 'cancelled'], true)) {
            throw new TrackingException('invalid_status', 'Escolha o entregador depois de começar o preparo e antes de o pedido sair.', 409);
        }
        if ($d->mode === 'network' && $d->status === 'assigned') {
            throw new TrackingException('courier_assigned', 'Um entregador da rede já aceitou este pedido.', 409);
        }
    }

    private function hand(Order $o, Delivery $d, array $set): void
    {
        DB::transaction(function () use ($o, $d, $set) {
            $d = Delivery::lockForUpdate()->find($d->id);
            // Um entregador da rede pode ter aceitado agora mesmo
            $this->takeable($o, $d);
            DeliveryOffer::where('delivery_id', $d->id)->where('status', 'open')->update(['status' => 'lost']);
            $d->update($set + ['status' => 'assigned', 'assigned_at' => now()]);
            $o->update(['delivery_mode' => $set['mode']]);
        });
    }

    private function mark(Order $o, int $by, string $note): Order
    {
        if ($o->status === 'courier_assigned') {
            OrderEvent::create(['order_id' => $o->id, 'from_status' => $o->status, 'to_status' => $o->status, 'actor' => 'store', 'user_id' => $by, 'note' => $note, 'created_at' => now()]);

            return $o;
        }

        return $this->orders->move($o, 'courier_assigned', 'store', $by, $note);
    }

    // ------------------------------------------------------------------ o entregador

    public function mine(Courier $c, int $deliveryId): Delivery
    {
        return Delivery::with('order.store')->where('courier_id', $c->id)->findOrFail($deliveryId);
    }

    /** Desistiu antes de retirar: o pedido volta para a fila. */
    public function release(Courier $c, int $deliveryId, ?string $reason): void
    {
        $d = $this->mine($c, $deliveryId);
        if ($d->status !== 'assigned') {
            throw new TrackingException('invalid_status', 'Depois de retirar o pedido, fale com a loja para resolver.', 409);
        }
        $o = $this->orders->move($d->order, 'awaiting_courier', 'courier', $c->user_id, DlCatalog::clean($reason, 200) ?? 'Entregador desistiu');
        $d->update(['courier_id' => null, 'status' => 'waiting', 'assigned_at' => null]);
        DeliveryOffer::where('delivery_id', $d->id)->where('courier_id', $c->id)->update(['status' => 'refused']);
        if ($d->mode === 'network') {
            $this->search($o->refresh());
        }
        $this->notifier->send(DlAccess::userIds($d->store_id, ['dispatch']), 'store', 'released', 'Entregador desistiu', "O pedido {$o->code} precisa de outro entregador.", "/painel/{$d->store_id}?aba=pedidos&pedido={$o->id}", $o);
    }

    public function pickup(Courier $c, int $deliveryId): Order
    {
        return $this->orders->move($this->mine($c, $deliveryId)->order, 'on_the_way', 'courier', $c->user_id);
    }

    /** Conclui com o código que está no pedido do cliente. */
    public function finish(Courier $c, int $deliveryId, string $code): Order
    {
        $o = $this->mine($c, $deliveryId)->order;
        if ($o->status === 'delivered') {
            return $o;
        }
        $this->orders->checkCode($o, $code);

        return $this->orders->move($o, 'delivered', 'courier', $c->user_id);
    }

    // ------------------------------------------------------------------ acerto loja → entregador

    /** A loja marca que pagou; o entregador confirma. A plataforma não guarda nem repassa este dinheiro. */
    public function paid(Store $s, int $courierId): int
    {
        return Delivery::where('store_id', $s->id)->where('courier_id', $courierId)->where('status', 'done')->whereNull('paid_at')->where('pay_cents', '>', 0)->update(['paid_at' => now()]);
    }

    public function confirmPay(Courier $c, int $storeId): int
    {
        return Delivery::where('store_id', $storeId)->where('courier_id', $c->id)->whereNotNull('paid_at')->whereNull('pay_confirmed_at')->update(['pay_confirmed_at' => now()]);
    }

    /** @return list<array> valores por loja/entregador, em aberto e aguardando confirmação */
    public function owed(string $by, int $id): array
    {
        $other = $by === 'store_id' ? 'courier_id' : 'store_id';

        return DB::table('dl_deliveries')->where($by, $id)->whereNotNull('courier_id')->where('status', 'done')->where('pay_cents', '>', 0)->whereNull('pay_confirmed_at')->groupBy($other)
            ->selectRaw("{$other} AS other_id, COUNT(*) AS n, SUM(CASE WHEN paid_at IS NULL THEN pay_cents ELSE 0 END) AS open_cents, SUM(CASE WHEN paid_at IS NOT NULL THEN pay_cents ELSE 0 END) AS paid_cents")->get()
            ->map(fn ($r) => ['id' => (int) $r->other_id, 'name' => $by === 'store_id' ? Courier::whereKey($r->other_id)->value('name') : Store::withTrashed()->whereKey($r->other_id)->value('name'), 'count' => (int) $r->n, 'open_cents' => (int) $r->open_cents, 'paid_cents' => (int) $r->paid_cents])->all();
    }
}
