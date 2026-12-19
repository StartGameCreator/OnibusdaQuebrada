<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Item do pedido de compra. */
class PurchaseOrderItem extends Model
{
    protected $table = 'mc_purchase_order_items';

    protected $fillable = ['purchase_order_id', 'item_type', 'item_id', 'description', 'unit', 'quantity', 'received_quantity', 'unit_cost_cents', 'total_cents'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'received_quantity' => 'float'];
    }

    public $timestamps = false;
}
