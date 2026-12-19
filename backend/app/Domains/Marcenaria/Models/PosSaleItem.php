<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Item da venda de balcão (produto, serviço, peça cortada, sobra). */
class PosSaleItem extends Model
{
    protected $table = 'mc_pos_sale_items';

    public $timestamps = false;

    protected $fillable = ['sale_id', 'product_id', 'offcut_id', 'kind', 'description', 'unit', 'quantity', 'unit_price_cents', 'gross_cents', 'discount_cents', 'total_cents', 'cost_cents', 'spec', 'cut_status', 'cut_done_at', 'cut_done_by', 'position', 'returned_quantity'];

    protected function casts(): array
    {
        return ['spec' => 'array', 'quantity' => 'float', 'returned_quantity' => 'float', 'cut_done_at' => 'datetime'];
    }
}
