<?php

namespace App\Domains\Delivery\Jobs;

use App\Domains\Delivery\Models\Order;
use App\Domains\Delivery\Services\PaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Devolve um pedido pago que foi cancelado. Se falhar, a conciliação tenta de novo. */
class RefundOrder implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $orderId) {}

    public function handle(PaymentService $payments): void
    {
        $o = Order::where('status', 'refund_requested')->find($this->orderId);
        $o && $payments->refund($o, $o->close_reason ?? 'pedido cancelado');
    }
}
