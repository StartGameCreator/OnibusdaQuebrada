<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentAccount extends Model
{
    protected $table = 'bb_payment_accounts';

    protected $fillable = ['shop_id', 'provider', 'mp_user_id', 'access_token', 'refresh_token', 'public_key', 'expires_at', 'live_mode', 'status', 'connected_at'];

    protected $hidden = ['access_token', 'refresh_token'];

    protected function casts(): array
    {
        return ['access_token' => 'encrypted', 'refresh_token' => 'encrypted', 'expires_at' => 'datetime', 'connected_at' => 'datetime', 'live_mode' => 'boolean'];
    }
}
