<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Conta Mercado Pago da própria loja. Uma por loja; os tokens nunca saem daqui. */
class PaymentAccount extends Model
{
    protected $table = 'dl_payment_accounts';

    protected $hidden = ['access_token', 'refresh_token'];

    protected $fillable = ['store_id', 'mp_user_id', 'access_token', 'refresh_token', 'public_key', 'live_mode', 'status', 'expires_at', 'connected_at', 'connected_by'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'live_mode' => 'boolean', 'expires_at' => 'datetime', 'connected_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
