<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $table = 'mc_payments';

    protected $fillable = ['order_id', 'workshop_id', 'provider', 'provider_payment_id', 'preference_id', 'idempotency_key', 'method', 'status', 'amount_cents', 'fee_cents',
        'marketplace_fee_cents', 'net_cents', 'installments', 'provider_data', 'approved_at'];

    protected function casts(): array
    {
        return ['provider_data' => 'array', 'approved_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
