<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Administration\Services\AuditLogger;
use App\Domains\Delivery\Engine\DlError;
use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Jobs\RefundOrder;
use App\Domains\Delivery\Models\Address;
use App\Domains\Delivery\Models\Coupon;
use App\Domains\Delivery\Models\CouponUse;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\DeliveryOffer;
use App\Domains\Delivery\Models\LedgerEntry;
use App\Domains\Delivery\Models\LoyaltyEntry;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\OrderEvent;
use App\Domains\Delivery\Models\OrderItem;
use App\Domains\Delivery\Models\Payment;
use App\Domains\Delivery\Models\Product;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Delivery\Support\DlSettings;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Pedido: criação e toda mudança de status. Cada mudança passa por move(), com o pedido travado, a regra do
 * Engine\OrderFlow, um evento no histórico e os efeitos (estoque, cupom, pontos, acerto, reembolso).
 */
class OrderService
{
    public function __construct(private readonly QuoteService $quotes, private readonly DlNotifier $notifier, private readonly AuditLogger $audit) {}

    /**
     * @param  array{request_key:string, kind:string, items:array, pay_method:string, phone:string, expected_total_cents:int, address_id?:?int, coupon?:?string, use_points?:bool, note?:?string, change_for_cents?:?int, adult?:bool}  $d
     */
    public function create(User $u, Store $store, array $d): Order
    {
        if ($old = $this->same($u, $d['request_key'])) {
            return $old;
        }
        $phone = DlCatalog::phone($d['phone']) ?? throw new TrackingException('invalid_phone', 'Informe um celular com DDD para a loja falar com você.', 422);
        $address = null;
        if ($d['kind'] === 'delivery') {
            $address = Address::with('municipality')->where('user_id', $u->id)->find($d['address_id'] ?? 0) ?? throw new TrackingException('no_address', 'Escolha o endereço de entrega.', 422);
        }
        if (Order::where('user_id', $u->id)->whereIn('status', [...OrderFlow::UNPAID, ...OrderFlow::OPEN])->count() >= DlSettings::int('max_open_customer')) {
            throw new TrackingException('too_many_orders', 'Você já tem vários pedidos em aberto. Espere um deles terminar.', 429);
        }
        try {
            $o = DB::transaction(function () use ($u, $store, $d, $phone, $address) {
                $s = Store::with('categories')->lockForUpdate()->findOrFail($store->id);
                $open = StoreService::openNow($s);
                if (! $open['ok']) {
                    throw new TrackingException('store_closed', "{$s->name}: ".mb_strtolower($open['label']).'.', 409);
                }
                $point = $address ? $address->latLng() + ['municipality_id' => $address->municipality_id, 'neighborhood' => $address->neighborhood] : null;
                $q = $this->quotes->quote($s, $u, ['kind' => $d['kind'], 'items' => $d['items'], 'coupon' => $d['coupon'] ?? null, 'use_points' => ! empty($d['use_points']), 'point' => $point], true);
                $this->check($s, $q, $d);

                return $this->store($u, $s, $q, $d, $phone, $address);
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            return $this->same($u, $d['request_key']) ?? throw $e;   // dois toques ao mesmo tempo: um pedido só
        }
        if ($o->status === 'received') {
            $this->arrived($o);
        }

        return $o->refresh();
    }

    private function same(User $u, string $key): ?Order
    {
        return Order::where('user_id', $u->id)->where('request_key', $key)->first();
    }

    private function check(Store $s, array $q, array $d): void
    {
        if ($q['delivery']['error'] !== null) {
            throw new TrackingException($q['delivery']['error_code'], $q['delivery']['error'], 422);
        }
        if ($q['missing_cents'] > 0) {
            throw new TrackingException('min_order', 'Faltam R$ '.number_format($q['missing_cents'] / 100, 2, ',', '.').' para o pedido mínimo desta loja.', 422);
        }
        if ($q['adults_only'] && empty($d['adult'])) {
            throw new TrackingException('adults_only', 'Há produto só para maiores de 18 anos. Confirme a sua idade; o documento pode ser pedido na entrega.', 422);
        }
        // O preço mudou entre a tela e o toque: a pessoa confirma de novo, nunca é cobrada de surpresa
        if ((int) $d['expected_total_cents'] !== $q['total_cents']) {
            throw new TrackingException('total_changed', 'O valor do pedido mudou. Confira o novo total e confirme.', 409);
        }
        if ($q['total_cents'] > 0 && ! in_array($d['pay_method'], $this->quotes->methods($s), true)) {
            throw new TrackingException('pay_method', 'Esta forma de pagamento não está disponível nesta loja.', 422);
        }
        if ($d['pay_method'] === 'cash' && ! empty($d['change_for_cents']) && $d['change_for_cents'] < $q['total_cents']) {
            throw new TrackingException('change', 'O valor para troco precisa ser maior que o total.', 422);
        }
    }

    private function store(User $u, Store $s, array $q, array $d, string $phone, ?Address $address): Order
    {
        $online = $d['pay_method'] === 'online' && $q['total_cents'] > 0;
        $status = $online ? 'awaiting_payment' : 'received';
        do {
            $code = DlCatalog::code('DF');
        } while (Order::where('code', $code)->exists());
        $minutes = DlSettings::int($online ? 'pay_minutes' : 'accept_minutes');
        $o = Order::create(['code' => $code, 'request_key' => $d['request_key'], 'store_id' => $s->id, 'user_id' => $u->id, 'status' => $status, 'kind' => $d['kind'], 'delivery_mode' => $d['kind'] === 'delivery' ? $s->delivery_mode : null,
            'pay_method' => $d['pay_method'], 'pay_status' => $q['total_cents'] === 0 ? 'void' : ($online ? 'awaiting' : 'on_delivery'), 'customer_name' => $u->name, 'customer_phone' => $phone,
            'address' => $address?->snapshot(), 'neighborhood' => $address?->neighborhood, 'municipality_id' => $address?->municipality_id, 'distance_m' => $q['delivery']['distance_m'],
            'subtotal_cents' => $q['subtotal_cents'], 'delivery_cents' => (int) $q['delivery']['fee'], 'discount_store_cents' => $q['discount_store_cents'], 'discount_platform_cents' => $q['discount_platform_cents'], 'total_cents' => $q['total_cents'],
            'change_for_cents' => $d['pay_method'] === 'cash' ? ($d['change_for_cents'] ?? null) ?: null : null, 'discounts' => $q['discounts'],
            'terms' => ['store' => $s->name, 'commission' => $q['commission'], 'eta' => $q['eta'], 'min_order_cents' => $s->min_order_cents], 'commission_cents' => $q['commission']['amount_cents'], 'coupon_id' => $q['coupon']?->id, 'points_used' => $q['points_used'],
            'note' => DlCatalog::clean($d['note'] ?? null, 400), 'confirm_code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), 'expires_at' => now()->addMinutes($minutes), 'received_at' => $online ? null : now(),
            'expected_at' => now()->addMinutes($q['eta']['max']), 'stock_taken' => true]);
        foreach ($q['lines'] as $l) {
            OrderItem::create(array_diff_key($l, ['adults_only' => 1, 'photo' => 1]) + ['order_id' => $o->id]);
        }
        // Estoque reservado já aqui (as linhas estão travadas): dois clientes não levam a última unidade
        foreach ($q['lines'] as $l) {
            Product::whereKey($l['product_id'])->where('track_stock', true)->decrement('stock', $l['qty']);
        }
        if ($q['coupon']) {
            $cents = array_sum(array_column(array_filter($q['discounts'], fn ($x) => $x['type'] === 'coupon'), 'cents'));
            CouponUse::create(['coupon_id' => $q['coupon']->id, 'user_id' => $u->id, 'order_id' => $o->id, 'discount_cents' => $cents, 'created_at' => now()]);
            $q['coupon']->increment('used');
        }
        if ($q['points_used']) {
            LoyaltyEntry::create(['store_id' => $s->id, 'user_id' => $u->id, 'order_id' => $o->id, 'kind' => 'use', 'points' => -$q['points_used'], 'created_at' => now()]);
        }
        $this->event($o, null, $status, 'customer', $u->id, null);

        return $o;
    }

    /** Pedido chegou à loja: avisa e, se ela escolheu, aceita sozinho. */
    private function arrived(Order $o): void
    {
        $this->notifier->order($o, 'received');
        if ($o->store->auto_accept) {
            $this->move($o, 'accepted', 'system', null, 'Aceite automático da loja');
        }
    }

    private function event(Order $o, ?string $from, string $to, string $actor, ?int $userId, ?string $note): void
    {
        OrderEvent::create(['order_id' => $o->id, 'from_status' => $from, 'to_status' => $to, 'actor' => $actor, 'user_id' => $userId, 'note' => $note ? mb_substr($note, 0, 300) : null, 'created_at' => now()]);
    }

    public static function context(Order $o): array
    {
        return ['kind' => $o->kind, 'paid_online' => $o->pay_method === 'online' && in_array($o->pay_status, ['approved', 'refunding'], true), 'was_delivered' => $o->delivered_at !== null];
    }

    /**
     * Única porta de mudança de status.
     *
     * @param  array  $set  campos extras gravados junto (prazo de preparo, por exemplo)
     */
    public function move(Order $order, string $to, string $actor, ?int $userId = null, ?string $note = null, array $set = []): Order
    {
        $o = DB::transaction(function () use ($order, $to, $actor, $userId, $note, $set) {
            $o = Order::lockForUpdate()->findOrFail($order->id);
            $from = $o->status;
            if ($from === $to) {
                return null;    // repetição do mesmo toque ou aviso
            }
            try {
                OrderFlow::assert(self::context($o), $from, $to, $actor);
            } catch (DlError $e) {
                throw new TrackingException($e->key, $e->getMessage(), 409);
            }
            $o->fill($set + ['status' => $to]);
            $this->effects($o, $from, $to, $actor, $note);
            $o->save();
            $this->event($o, $from, $to, $actor, $userId, $note);

            return $o;
        }, 3);
        if (! $o) {
            return $order->refresh();
        }
        if ($to === 'cancelled') {
            $this->notifier->order($o, 'cancelled');
            if (self::context($o)['paid_online']) {
                $this->move($o, 'refund_requested', 'system', null, 'Pedido pago e cancelado: devolução automática');
                RefundOrder::dispatch($o->id);
            }
        } elseif ($to === 'payment_approved') {
            $this->notifier->order($o, 'paid');
            $this->arrivedAfterPayment($o);
        } else {
            $this->notifier->order($o, $to);
        }

        return $order->refresh();
    }

    private function arrivedAfterPayment(Order $o): void
    {
        $this->move($o, 'received', 'system', null, null, ['received_at' => now(), 'expires_at' => now()->addMinutes(DlSettings::int('accept_minutes'))]);
        if ($o->store->auto_accept) {
            $this->move($o, 'accepted', 'system', null, 'Aceite automático da loja');
        }
    }

    private function effects(Order $o, string $from, string $to, string $actor, ?string $note): void
    {
        $now = now();
        switch ($to) {
            case 'accepted':
                $minutes = (int) ($o->prep_minutes ?: $o->store->prep_max);
                $ride = max(0, (int) ($o->terms['eta']['max'] ?? 0) - $o->store->prep_max);
                $o->fill(['accepted_at' => $now, 'expires_at' => null, 'prep_minutes' => $minutes, 'expected_at' => $now->copy()->addMinutes($minutes + $ride)]);
                if ($o->kind === 'delivery') {
                    Delivery::firstOrCreate(['order_id' => $o->id], ['store_id' => $o->store_id, 'mode' => $o->delivery_mode, 'status' => 'waiting']);
                }
                break;
            case 'ready_pickup':
            case 'awaiting_courier':
            case 'courier_assigned':
                $o->ready_at ??= $now;
                break;
            case 'on_the_way':
                Delivery::where('order_id', $o->id)->update(['status' => 'picked', 'picked_at' => $now]);
                break;
            case 'delivered':
                if ($from !== 'refund_requested') {
                    $this->close($o);
                }
                break;
            case 'cancelled':
                $o->fill(['cancelled_at' => $now, 'closed_by' => match ($actor) {
                    'payment' => 'system', default => $actor
                }, 'close_reason' => $note, 'expires_at' => null]);
                in_array($o->pay_status, ['awaiting', 'pending', 'on_delivery'], true) && $o->pay_status = 'void';
                $this->giveBack($o);
                $d = Delivery::where('order_id', $o->id)->first();
                if ($d) {
                    DeliveryOffer::where('delivery_id', $d->id)->where('status', 'open')->update(['status' => 'lost']);
                    $d->update(['status' => 'cancelled']);
                }
                break;
            case 'refund_requested':
                // Só vira "devolvendo" quando a devolução é certa (cancelado); pedido do cliente espera a loja
                $o->pay_status = $o->delivered_at === null ? 'refunding' : 'approved';
                break;
            case 'refunded':
                $o->pay_status = 'refunded';
                $this->reverse($o);
                break;
        }
    }

    /** Pedido concluído: pagamento na porta, contadores, pontos e acerto da comissão. */
    private function close(Order $o): void
    {
        $o->delivered_at = now();
        $o->pay_status === 'on_delivery' && $o->pay_status = 'received';
        $d = Delivery::where('order_id', $o->id)->first();
        if ($d) {
            $d->update(['status' => 'done', 'done_at' => now()]);
            $d->courier_id && Courier::whereKey($d->courier_id)->increment('done_count');
        }
        DB::table('dl_stores')->where('id', $o->store_id)->increment('sold_count');
        foreach ($o->items as $i) {
            $i->product_id && DB::table('dl_products')->where('id', $i->product_id)->increment('sold_count', $i->qty);
        }
        $l = $o->store->loyalty;
        $paid = $o->subtotal_cents - $o->discount_store_cents;
        if (! empty($l['enabled']) && $o->user_id && $paid > 0 && ($pts = intdiv($paid, 100) * $l['points_per_real'])) {
            LoyaltyEntry::firstOrCreate(['order_id' => $o->id, 'kind' => 'earn'], ['store_id' => $o->store_id, 'user_id' => $o->user_id, 'points' => $pts, 'created_at' => now()]);
        }
        // Se a comissão já saiu no split, fica registrada como paga; senão, em aberto no acerto
        $split = Payment::where('order_id', $o->id)->where('status', 'approved')->where('fee_cents', '>', 0)->exists();
        foreach (['commission' => $o->commission_cents, 'coupon_credit' => -$o->discount_platform_cents] as $kind => $cents) {
            if ($cents !== 0) {
                LedgerEntry::firstOrCreate(['order_id' => $o->id, 'kind' => $kind], ['store_id' => $o->store_id, 'amount_cents' => $cents, 'status' => $split ? 'split' : 'open', 'note' => "Pedido {$o->code}"]);
            }
        }
    }

    /** Cancelou: estoque, cupom e pontos usados voltam. */
    private function giveBack(Order $o): void
    {
        if ($o->stock_taken) {
            foreach ($o->items as $i) {
                $i->product_id && Product::whereKey($i->product_id)->where('track_stock', true)->increment('stock', $i->qty);
            }
            $o->stock_taken = false;
        }
        if ($o->coupon_id && CouponUse::where('order_id', $o->id)->delete()) {
            Coupon::whereKey($o->coupon_id)->where('used', '>', 0)->decrement('used');
        }
        if ($o->points_used && $o->user_id) {
            LoyaltyEntry::firstOrCreate(['order_id' => $o->id, 'kind' => 'back'], ['store_id' => $o->store_id, 'user_id' => $o->user_id, 'points' => $o->points_used, 'created_at' => now()]);
        }
    }

    /** Devolvido depois de entregue: a comissão é desfeita com outro lançamento e os pontos ganhos saem. */
    private function reverse(Order $o): void
    {
        if ($o->delivered_at === null) {
            return;
        }
        $sum = (int) LedgerEntry::where('order_id', $o->id)->whereIn('kind', ['commission', 'coupon_credit'])->where('status', '!=', 'split')->sum('amount_cents');
        if ($sum !== 0) {
            LedgerEntry::firstOrCreate(['order_id' => $o->id, 'kind' => 'reversal'], ['store_id' => $o->store_id, 'amount_cents' => -$sum, 'status' => 'open', 'note' => "Devolução do pedido {$o->code}"]);
        }
        $earned = (int) LoyaltyEntry::where('order_id', $o->id)->where('kind', 'earn')->value('points');
        if ($earned && $o->user_id) {
            LoyaltyEntry::firstOrCreate(['order_id' => $o->id, 'kind' => 'back'], ['store_id' => $o->store_id, 'user_id' => $o->user_id, 'points' => -$earned, 'created_at' => now()]);
        }
    }

    // ------------------------------------------------------------------ código de entrega

    /** Confere o código que o cliente mostra. Cinco erros travam e a loja precisa concluir com motivo. */
    public function checkCode(Order $o, string $code): void
    {
        if ($o->code_attempts >= 5) {
            throw new TrackingException('code_locked', 'Muitas tentativas. Peça para a loja concluir o pedido.', 423);
        }
        if (! hash_equals($o->confirm_code, trim($code))) {
            $o->increment('code_attempts');
            throw new TrackingException('wrong_code', 'Código diferente do que está no pedido do cliente.', 422);
        }
    }

    // ------------------------------------------------------------------ prazos

    /** Sem pagamento no prazo ou sem resposta da loja: cancela sozinho. O pagamento é conferido antes (PaymentService). */
    public function expire(): int
    {
        $n = 0;
        foreach (Order::where('status', 'received')->where('expires_at', '<', now())->limit(200)->get() as $o) {
            try {
                $this->move($o, 'cancelled', 'system', null, 'A loja não respondeu a tempo.');
                $n++;
            } catch (TrackingException) {
                // a loja aceitou no mesmo instante
            }
        }

        return $n;
    }

    /** LGPD: tira os dados pessoais do pedido encerrado. Valores e itens ficam para o acerto. */
    public function anonymize(Order $o): void
    {
        $o->update(['customer_name' => null, 'customer_phone' => null, 'address' => null, 'neighborhood' => null, 'note' => null, 'user_id' => null]);
        OrderItem::where('order_id', $o->id)->update(['note' => null]);
    }

    public function purge(): void
    {
        $limit = now()->subDays((int) config('onibus.delivery.order_retention_days'));
        Order::whereIn('status', ['delivered', 'cancelled', 'refunded'])->where('created_at', '<', $limit)->where(fn ($q) => $q->whereNotNull('customer_phone')->orWhereNotNull('address'))->limit(1000)->get()
            ->each(fn (Order $o) => $o->update(['customer_name' => null, 'customer_phone' => null, 'address' => null, 'note' => null]));
    }
}
