<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class ShopProduct extends Model
{
    protected $table = 'bb_shop_products';

    protected $fillable = ['shop_id', 'name', 'price_cents', 'stock', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
