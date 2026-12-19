<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class InventoryMovement extends Model
{
    protected $table = 'mc_inventory_movements';

    public const UPDATED_AT = null;

    protected $fillable = ['inventory_id', 'kind', 'quantity', 'ref_type', 'ref_id', 'user_id', 'note'];

    protected function casts(): array
    {
        return ['quantity' => 'float'];
    }
}
