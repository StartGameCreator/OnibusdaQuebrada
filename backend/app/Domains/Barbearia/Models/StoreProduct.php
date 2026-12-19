<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class StoreProduct extends Model
{
    protected $table = 'bb_store_products';

    protected $fillable = ['remote_id', 'name', 'summary', 'brand', 'url', 'image_url', 'price_cents', 'promo_cents', 'in_stock', 'category_ids', 'tags', 'featured', 'remote_updated_at'];

    protected function casts(): array
    {
        return ['category_ids' => 'array', 'in_stock' => 'boolean', 'featured' => 'boolean', 'remote_updated_at' => 'datetime'];
    }
}
