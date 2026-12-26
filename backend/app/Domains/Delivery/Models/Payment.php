<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cobrança na conta Mercado Pago da loja do pedido. */
class Payment extends Model
{
    protected $table = 'dl_payments';

    protected $fillable = ['order_id', 'store_id', 'mp_user_id', 'amount_cents', 'fee_cents', 'status', 'idempotency_key', 'preference_id', 'checkout_url', 'mp_payment_id', 'mp_method', 'refund_reason', 'last_error', 'approved_at', 'refunded_at', 'checked_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'refunded_at' => 'datetime', 'checked_at' => 'datetime', 'amount_cents' => 'integer', 'fee_cents' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
