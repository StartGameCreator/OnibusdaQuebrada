<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Preço de um produto numa tabela de preço. */
class ProductPrice extends Model
{
    protected $table = 'mc_product_prices';

    protected $fillable = ['price_table_id', 'product_id', 'price_cents'];

    protected function casts(): array
    {
        return [];
    }
}
