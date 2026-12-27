<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Engine\OrderFlow;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Ticket;
use App\Domains\Delivery\Models\TicketMessage;
use App\Domains\Delivery\Support\DlCatalog;
use App\Domains\Identity\Models\User;
use App\Domains\Tracking\Exceptions\TrackingException;

/** Atendimento sempre ligado a um pedido: cliente, loja e, se preciso, a equipe da plataforma. */
class TicketService
{
    public function __construct(private readonly DlNotifier $notifier) {}

    public function open(User $u, Order $o, string $subject, string $body): Ticket
    {
        if (in_array($o->status, OrderFlow::UNPAID, true)) {
            throw new TrackingException('invalid_status', 'Conclua o pagamento antes de falar com a loja sobre este pedido.', 409);
        }
        $t = Ticket::where('order_id', $o->id)->where('status', '!=', 'closed')->first() ?? Ticket::create(['order_id' => $o->id, 'store_id' => $o->store_id, 'user_id' => $u->id, 'subject' => $subject, 'status' => 'open']);
        $this->say($t, 'customer', $u, $body);

        return $t;
    }

    public function say(Ticket $t, string $author, User $u, string $body): void
    {
        if ($t->status === 'closed') {
            throw new TrackingException('closed', 'Este atendimento já foi encerrado.', 409);
        }
        $text = DlCatalog::clean($body, 1500) ?? throw new TrackingException('empty', 'Escreva a mensagem.', 422);
        if ($t->messages()->where('author', $author)->where('created_at', '>', now()->subHour())->count() >= 20) {
            throw new TrackingException('too_many', 'Muitas mensagens em pouco tempo. Espere a resposta.', 429);
        }
        TicketMessage::create(['ticket_id' => $t->id, 'author' => $author, 'user_id' => $u->id, 'body' => $text, 'created_at' => now()]);
        $t->update(['status' => $author === 'customer' ? 'open' : 'answered']);
        $t->touch();
        if ($author === 'customer') {
            $this->notifier->send(DlAccess::userIds($t->store_id, ['orders']), 'store', 'ticket', 'Mensagem de cliente', "Sobre o pedido {$t->order->code}.", "/painel/{$t->store_id}?aba=atendimento", $t->order);
        } elseif ($t->user_id) {
            $this->notifier->send([$t->user_id], 'customer', 'ticket', $author === 'staff' ? 'Resposta da equipe' : 'Resposta da loja', "Sobre o pedido {$t->order->code}.", "/pedido/{$t->order->code}", $t->order);
        }
    }

    public function close(Ticket $t): void
    {
        $t->update(['status' => 'closed']);
    }
}
