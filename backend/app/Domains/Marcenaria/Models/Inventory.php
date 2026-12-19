<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Saldo de estoque de um material (chapa, fita) ou ferragem da marcenaria. */
class Inventory extends Model
{
    protected $table = 'mc_inventory';

    protected $fillable = ['workshop_id', 'warehouse_id', 'item_type', 'item_id', 'quantity', 'unit', 'min_quantity', 'location', 'avg_cost_cents'];

    protected function casts(): array
    {
        return ['quantity' => 'float', 'min_quantity' => 'float'];
    }
}
