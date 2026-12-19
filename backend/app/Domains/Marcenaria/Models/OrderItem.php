<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItem extends Model
{
    protected $table = 'mc_order_items';

    public $timestamps = false;

    protected $fillable = ['order_id', 'kind', 'description', 'quantity', 'unit_price_cents', 'total_cents', 'digital_product_id'];
}
