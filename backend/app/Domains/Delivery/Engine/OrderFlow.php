<?php

namespace App\Domains\Delivery\Engine;

/**
 * Máquina de estados do pedido (PHP puro). Diz quem pode levar o pedido de um estado a outro, conforme a entrega e o
 * pagamento. Nenhum outro lugar decide transição.
 */
final class OrderFlow
{
    public const LABELS = [
        'awaiting_payment' => 'Aguardando pagamento', 'payment_pending' => 'Pagamento pendente', 'payment_approved' => 'Pagamento aprovado', 'received' => 'Pedido recebido', 'accepted' => 'Pedido aceito',
        'preparing' => 'Em preparação', 'ready_pickup' => 'Pronto para retirada', 'awaiting_courier' => 'Aguardando entregador', 'courier_assigned' => 'Entregador atribuído', 'on_the_way' => 'Saiu para entrega',
        'delivered' => 'Entregue', 'cancelled' => 'Cancelado', 'refund_requested' => 'Reembolso solicitado', 'refunded' => 'Reembolsado',
    ];

    /** Pedidos que ocupam a cozinha (contam na capacidade da loja). */
    public const OPEN = ['received', 'accepted', 'preparing', 'ready_pickup', 'awaiting_courier', 'courier_assigned', 'on_the_way'];

    /** Ainda sem pagamento confirmado: a loja não vê. */
    public const UNPAID = ['awaiting_payment', 'payment_pending'];

    /** de => [para => quem pode] */
    private const MOVES = [
        'awaiting_payment' => ['payment_pending' => ['payment'], 'payment_approved' => ['payment'], 'cancelled' => ['customer', 'system', 'staff']],
        'payment_pending' => ['payment_approved' => ['payment'], 'cancelled' => ['customer', 'system', 'staff', 'payment']],
        'payment_approved' => ['received' => ['system'], 'cancelled' => ['staff']],
        'received' => ['accepted' => ['store', 'system'], 'cancelled' => ['customer', 'store', 'staff', 'system']],
        'accepted' => ['preparing' => ['store'], 'cancelled' => ['store', 'staff']],
        'preparing' => ['ready_pickup' => ['store'], 'awaiting_courier' => ['store'], 'courier_assigned' => ['store'], 'cancelled' => ['store', 'staff']],
        'ready_pickup' => ['delivered' => ['store'], 'cancelled' => ['store', 'staff']],
        'awaiting_courier' => ['courier_assigned' => ['store', 'courier'], 'on_the_way' => ['store'], 'cancelled' => ['store', 'staff']],
        'courier_assigned' => ['awaiting_courier' => ['store', 'courier', 'system'], 'on_the_way' => ['courier', 'store'], 'cancelled' => ['store', 'staff']],
        'on_the_way' => ['delivered' => ['courier', 'store'], 'cancelled' => ['staff']],
        'delivered' => ['refund_requested' => ['customer', 'store', 'staff']],
        'cancelled' => ['refund_requested' => ['system', 'store', 'staff']],
        // Recusar o reembolso devolve ao estado de onde veio
        'refund_requested' => ['refunded' => ['payment'], 'delivered' => ['store', 'staff']],
        'refunded' => [],
    ];

    /** Só pedidos para entrega passam por estes. */
    private const DELIVERY_ONLY = ['awaiting_courier', 'courier_assigned', 'on_the_way'];

    /** @param array{kind:string, paid_online:bool, was_delivered?:bool} $o */
    public static function can(array $o, string $from, string $to, string $actor): bool
    {
        if (! in_array($actor, self::MOVES[$from][$to] ?? [], true)) {
            return false;
        }
        if ($o['kind'] === 'pickup' && in_array($to, self::DELIVERY_ONLY, true)) {
            return false;
        }
        if ($o['kind'] === 'delivery' && $to === 'ready_pickup') {
            return false;
        }
        if ($to === 'refund_requested' && ! $o['paid_online']) {
            return false;
        }

        return ! ($from === 'refund_requested' && $to === 'delivered' && ! ($o['was_delivered'] ?? false));
    }

    public static function assert(array $o, string $from, string $to, string $actor): void
    {
        if (! self::can($o, $from, $to, $actor)) {
            throw new DlError('invalid_transition', 'O pedido está em “'.(self::LABELS[$from] ?? $from).'” e não pode ir para “'.(self::LABELS[$to] ?? $to).'” por aqui.');
        }
    }

    /** Linha do tempo que o cliente vê: [chave, rótulo]. */
    public static function steps(string $kind, bool $online): array
    {
        $s = $online ? [['payment_approved', 'Pagamento aprovado']] : [];
        $s = [...$s, ['received', 'Pedido recebido'], ['accepted', 'Pedido aceito'], ['preparing', 'Em preparação']];

        return $kind === 'pickup' ? [...$s, ['ready_pickup', 'Pronto para retirar'], ['delivered', 'Retirado']]
            : [...$s, ['awaiting_courier', 'Pedido pronto'], ['courier_assigned', 'Entregador atribuído'], ['on_the_way', 'Saiu para entrega'], ['delivered', 'Entregue']];
    }
}
