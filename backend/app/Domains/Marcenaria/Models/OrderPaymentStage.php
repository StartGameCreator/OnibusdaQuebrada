<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Etapa do cronograma de pagamento do pedido; vira conta a receber no gatilho. */
class OrderPaymentStage extends Model
{
    protected $table = 'mc_order_payment_stages';

    protected $fillable = ['workshop_id', 'order_id', 'position', 'label', 'trigger', 'due_on', 'due_days', 'amount_cents', 'status', 'transaction_id', 'billed_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'billed_at' => 'datetime'];
    }
}
