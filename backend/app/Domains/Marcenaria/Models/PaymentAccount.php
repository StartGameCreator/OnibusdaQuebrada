<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta Mercado Pago da marcenaria (OAuth). Tokens criptografados e nunca devolvidos pela API. */
class PaymentAccount extends Model
{
    protected $table = 'mc_payment_accounts';

    protected $fillable = ['workshop_id', 'provider', 'mp_user_id', 'access_token', 'refresh_token', 'public_key', 'expires_at', 'live_mode', 'status', 'connected_at'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime', 'live_mode' => 'boolean', 'connected_at' => 'datetime'];
    }
}
