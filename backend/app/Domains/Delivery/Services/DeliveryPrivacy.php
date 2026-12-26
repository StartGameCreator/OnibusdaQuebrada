<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Address;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\Favorite;
use App\Domains\Delivery\Models\LoyaltyEntry;
use App\Domains\Delivery\Models\Member;
use App\Domains\Delivery\Models\Notice;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\PaymentAccount;
use App\Domains\Delivery\Models\Push;
use App\Domains\Delivery\Models\Store;
use App\Domains\Delivery\Models\StoreCourier;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Models\TicketMessage;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** LGPD: o que sai do Delivery Food quando a conta é excluída (chamado por onibus:process-deletions). */
class DeliveryPrivacy
{
    public function __construct(private readonly OrderService $orders, private readonly ReviewService $reviews, private readonly CourierService $couriers) {}

    public function forget(User $u): void
    {
        foreach (Order::where('user_id', $u->id)->get() as $o) {
            if (in_array($o->status, [...OrderFlow::UNPAID, 'received'], true)) {
                try {
                    $o = $this->orders->move($o, 'cancelled', 'customer', $u->id, 'Conta excluída');
                } catch (TrackingException) {
                    // já andou: a loja termina e os dados pessoais saem do mesmo jeito
                }
            }
            $this->orders->anonymize($o);
        }
        $this->reviews->forget($u);
        TicketMessage::whereIn('ticket_id', Ticket::where('user_id', $u->id)->select('id'))->delete();
        foreach ([Ticket::class, Address::class, Favorite::class, LoyaltyEntry::class, Notice::class, Push::class] as $model) {
            $model::where('user_id', $u->id)->delete();
        }
        if ($c = Courier::where('user_id', $u->id)->first()) {
            Delivery::where('courier_id', $c->id)->whereIn('status', ['assigned', 'picked'])->update(['courier_id' => null]);
            $this->couriers->eraseDocs($c, 'rejected');
            StoreCourier::where('courier_id', $c->id)->delete();
            $c->delete();
        }
        foreach (Store::withTrashed()->where('owner_user_id', $u->id)->get() as $s) {
            PaymentAccount::where('store_id', $s->id)->delete();
            $s->forceFill(['legal_name' => null, 'responsible_name' => null, 'document' => null, 'document_hash' => null, 'email' => null, 'phone' => null, 'whatsapp' => null, 'online_payment' => false, 'paused' => true, 'paused_until' => null])->save();
            $s->trashed() || $s->delete();
        }
        Member::where('user_id', $u->id)->orWhere('invited_email', mb_strtolower((string) $u->email))->delete();
        StoreService::forgetCache();
    }
}
