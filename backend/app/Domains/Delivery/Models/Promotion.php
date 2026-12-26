<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class Promotion extends Model
{
    protected $table = 'dl_promotions';

    protected $fillable = ['store_id', 'name', 'kind', 'value', 'min_cents', 'product_ids', 'days', 'from_time', 'to_time', 'starts_at', 'ends_at', 'active'];

    protected function casts(): array
    {
        return ['product_ids' => 'array', 'days' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean', 'value' => 'integer', 'min_cents' => 'integer'];
    }
}
