<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepositPayment extends Model
{
    protected $table = 'bb_payments';

    protected $fillable = ['appointment_id', 'kind', 'amount_cents', 'status', 'idempotency_key', 'preference_id', 'mp_payment_id', 'checkout_url', 'approved_at', 'refunded_at'];

    protected function casts(): array
    {
        return ['approved_at' => 'datetime', 'refunded_at' => 'datetime'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }
}
