<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fotografia do produto no momento da compra: nunca é recalculada. */
class OrderItem extends Model
{
    protected $table = 'dl_order_items';

    public $timestamps = false;

    protected $fillable = ['order_id', 'product_id', 'name', 'sku', 'qty', 'list_cents', 'unit_cents', 'total_cents', 'options', 'note'];

    protected function casts(): array
    {
        return ['options' => 'array', 'qty' => 'integer', 'list_cents' => 'integer', 'unit_cents' => 'integer', 'total_cents' => 'integer'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
