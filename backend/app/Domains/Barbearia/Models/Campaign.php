<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Campaign extends Model
{
    protected $table = 'bb_campaigns';

    protected $fillable = ['shop_id', 'title', 'message', 'kind', 'audience', 'store_product_id', 'coupon_id', 'status', 'recipients', 'sent_at', 'created_by'];

    protected function casts(): array
    {
        return ['audience' => 'array', 'sent_at' => 'datetime'];
    }
}
