<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Coupon extends Model
{
    protected $table = 'bb_coupons';

    protected $fillable = ['shop_id', 'code', 'kind', 'value', 'min_cents', 'max_uses', 'per_user', 'starts_at', 'ends_at', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
