<?php

namespace App\Domains\Delivery\Services;

use App\Domains\Delivery\Jobs\SendNotice;
use App\Domains\Delivery\Models\Courier;
use App\Domains\Delivery\Models\Delivery;
use App\Domains\Delivery\Models\Notice;
use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Models\Push;
use App\Domains\Identity\Models\User;
use App\Domains\Messenger\Events\MessengerEvent;
use App\Integrations\Push\PushSender;
use App\Integrations\WhatsApp\WhatsAppGateway;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Avisos por canal, com a situação de verdade: "sent" só quando o servidor de e-mail aceitou; "tried" quando saiu para o
 * navegador (o Web Push não confirma leitura). WhatsApp automático só com provedor oficial, consentimento e modelo
 * aprovado: hoje não envia nada e o painel mostra o canal como indisponível.
 */
class DlNotifier
{
    /** evento => [título, texto, manda e-mail]. {l} loja, {p} pedido, {m} motivo */
    private const CUSTOMER = [
        'paid' => ['Pagamento aprovado', 'Recebemos a confirmação do pedido {p} em {l}.', true],
        'payment_pending' => ['Pagamento em análise', 'O pagamento do pedido {p} ainda não foi confirmado.', false],
        'received' => ['Pedido enviado', '{l} recebeu o pedido {p}. Aguarde a confirmação.', false],
        'accepted' => ['Pedido aceito', '{l} aceitou o pedido {p}.', true],
        'preparing' => ['Em preparação', '{l} começou a preparar o pedido {p}.', false],
        'ready_pickup' => ['Pronto para retirar', 'O pedido {p} está pronto em {l}. Leve o código do pedido.', true],
        'courier_assigned' => ['Entregador a caminho da loja', 'O pedido {p} já tem quem entregue.', false],
        'on_the_way' => ['Saiu para entrega', 'O pedido {p} está a caminho. Mostre o código ao receber.', false],
        'delivered' => ['Pedido concluído', 'O pedido {p} foi concluído. Conte como foi.', false],
        'cancelled' => ['Pedido cancelado', 'O pedido {p} em {l} foi cancelado. {m}', true],
        'refund_requested' => ['Reembolso em andamento', 'O reembolso do pedido {p} foi pedido.', false],
        'refunded' => ['Valor devolvido', 'O Mercado Pago confirmou a devolução do pedido {p}. O prazo para aparecer depende do meio usado.', true],
    ];

    /** evento => [título, permissões de quem recebe] */
    private const STORE = ['received' => ['Novo pedido', ['orders', 'kitchen']], 'cancelled' => ['Pedido cancelado', ['orders', 'kitchen', 'dispatch']], 'refund_requested' => ['Pedido de reembolso', ['payments']], 'delivered' => ['Pedido entregue', ['dispatch']]];

    public function __construct(private readonly PushSender $push, private readonly WhatsAppGateway $whatsapp) {}

    /** Chamar depois do commit. */
    public function order(Order $o, string $event): void
    {
        $name = (string) ($o->terms['store'] ?? 'a loja');
        $vars = ['{l}' => $name, '{p}' => $o->code, '{m}' => $o->close_reason ? "Motivo: {$o->close_reason}" : ''];
        if ($o->user_id && ($c = self::CUSTOMER[$event] ?? null)) {
            $this->send([$o->user_id], 'customer', $event, $c[0], trim(strtr($c[1], $vars)), "/pedido/{$o->code}", $o, $c[2]);
        }
        // A loja só sabe do pedido depois do pagamento: cancelar antes disso não vira aviso para ela
        if (($s = self::STORE[$event] ?? null) && $o->received_at) {
            $this->send(DlAccess::userIds($o->store_id, $s[1]), 'store', $event, $s[0], "Pedido {$o->code}", "/painel/{$o->store_id}?aba=pedidos&pedido={$o->id}", $o);
        }
        $courier = Delivery::where('order_id', $o->id)->value('courier_id');
        $courierUser = $courier ? (int) Courier::whereKey($courier)->value('user_id') : null;
        if ($courierUser && $event === 'cancelled') {
            $this->send([$courierUser], 'courier', $event, 'Entrega cancelada', "O pedido {$o->code} foi cancelado.", '/entregador', $o);
        }
        $this->live('dl.order', ['id' => $o->id, 'code' => $o->code, 'store_id' => $o->store_id, 'status' => $o->status], array_filter([$o->user_id, $courierUser, ...($o->received_at ? DlAccess::userIds($o->store_id, ['orders', 'kitchen', 'dispatch']) : [])]));
    }

    /** @param int[] $userIds */
    public function send(array $userIds, string $area, string $event, string $title, string $body, string $link, ?Order $o = null, bool $email = false): void
    {
        $withPush = $this->push->isEnabled() ? Push::whereIn('user_id', $userIds)->distinct()->pluck('user_id')->all() : [];
        foreach (array_unique($userIds) as $id) {
            $row = ['user_id' => $id, 'order_id' => $o?->id, 'area' => $area, 'event' => $event, 'title' => mb_substr($title, 0, 120), 'body' => mb_substr($body, 0, 400), 'link' => $link, 'created_at' => now()];
            Notice::create($row + ['channel' => 'internal', 'status' => 'delivered']);
            if (in_array($id, $withPush, true)) {
                SendNotice::dispatch(Notice::create($row + ['channel' => 'push', 'status' => 'queued'])->id);
            }
            if ($email) {
                $n = Notice::create($row + ['channel' => 'email', 'status' => $this->mailReady() ? 'queued' : 'unavailable']);
                $n->status === 'queued' && SendNotice::dispatch($n->id);
            }
        }
        $this->live('dl.notice', ['title' => $title, 'area' => $area, 'event' => $event], $userIds);
    }

    /** Como cada canal está de verdade, para o painel. */
    public function channels(): array
    {
        return ['internal' => true, 'email' => $this->mailReady(), 'push' => $this->push->isEnabled(), 'whatsapp' => $this->whatsapp->configured()];
    }

    /** E-mail de verdade só com servidor e remetente configurados (o modo "log" não envia nada). */
    public function mailReady(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'null', null], true) && filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL) && config('mail.from.address') !== 'hello@example.com';
    }

    public function deliver(Notice $n): void
    {
        if ($n->channel === 'push') {
            $this->push->send(Push::where('user_id', $n->user_id)->get(), $n->title, $n->body, DlView::site((string) $n->link));
            $n->update(['status' => 'tried', 'sent_at' => now()]);

            return;
        }
        $to = User::whereKey($n->user_id)->value('email');
        if (! $to) {
            $n->update(['status' => 'failed', 'error' => 'Sem endereço de e-mail.']);

            return;
        }
        $e = fn (string $v) => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = '<div style="font-family:Arial,sans-serif;max-width:480px;margin:auto;color:#171717"><p style="background:#FFD500;padding:12px 16px;font-weight:bold;margin:0">Delivery Food da Quebrada</p><h2>'.$e($n->title).'</h2><p>'.$e($n->body).'</p>'
            .'<p><a href="'.$e(DlView::site((string) $n->link)).'" style="background:#171717;color:#fff;padding:12px 18px;text-decoration:none;border-radius:8px;display:inline-block">Ver pedido</a></p>'
            .'<p style="color:#555;font-size:13px">Você recebeu este e-mail por causa de um pedido feito com a sua conta.</p></div>';
        try {
            Mail::html($html, fn ($m) => $m->to($to)->subject($n->title.' · Delivery Food da Quebrada'));
            $n->update(['status' => 'sent', 'sent_at' => now()]);
        } catch (Throwable $ex) {
            Log::warning('delivery.email', ['notice' => $n->id, 'e' => $ex::class]);
            $n->update(['status' => 'failed', 'error' => 'O servidor de e-mail recusou o envio.']);
        }
    }

    /** Aviso instantâneo na tela aberta. Se o WebSocket falhar, a página continua conferindo sozinha. */
    public function live(string $name, array $payload, array $ids): void
    {
        try {
            $ids && event(new MessengerEvent($name, $payload, array_values(array_unique(array_map(intval(...), $ids)))));
        } catch (Throwable $e) {
            Log::warning('delivery.live', ['e' => $e->getMessage()]);
        }
    }

    public function prune(): void
    {
        Notice::where('created_at', '<', now()->subMonths(3))->delete();
        Push::where('updated_at', '<', now()->subDays(90))->delete();   // o navegador renova a cada visita
    }
}
