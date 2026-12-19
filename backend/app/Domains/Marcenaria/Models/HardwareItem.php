<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Item de ferragem (catálogo central com workshop_id nulo, ou próprio da marcenaria). */
class HardwareItem extends Model
{
    protected $table = 'mc_hardware';

    protected $fillable = ['workshop_id', 'sku', 'manufacturer', 'model', 'category', 'engine_key', 'name', 'dimensions', 'load_capacity_kg', 'installation', 'compatibility',
        'unit_price_cents', 'supplier_id', 'active'];

    protected function casts(): array
    {
        return ['dimensions' => 'array', 'installation' => 'array', 'compatibility' => 'array', 'active' => 'boolean', 'load_capacity_kg' => 'float'];
    }
}
