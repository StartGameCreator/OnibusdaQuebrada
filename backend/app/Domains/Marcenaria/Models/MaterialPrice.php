<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class MaterialPrice extends Model
{
    protected $table = 'mc_material_prices';

    protected $fillable = ['material_id', 'workshop_id', 'supplier_id', 'price_sheet_cents', 'price_m2_cents', 'price_m_cents', 'available', 'stock_qty', 'price_updated_at'];

    protected function casts(): array
    {
        return ['available' => 'boolean', 'price_updated_at' => 'datetime', 'stock_qty' => 'float'];
    }
}
