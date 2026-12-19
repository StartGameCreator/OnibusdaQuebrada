<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $table = 'bb_sale_items';

    public $timestamps = false;

    protected $fillable = ['sale_id', 'kind', 'service_id', 'product_id', 'member_id', 'name', 'qty', 'unit_cents', 'total_cents', 'discount_cents', 'net_cents', 'commission_bp', 'commission_cents'];
}
