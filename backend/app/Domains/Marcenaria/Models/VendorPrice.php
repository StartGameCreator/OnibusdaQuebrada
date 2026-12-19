<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico de preço de compra por fornecedor e item. */
class VendorPrice extends Model
{
    protected $table = 'mc_vendor_prices';

    protected $fillable = ['workshop_id', 'vendor_id', 'item_type', 'item_id', 'unit_cost_cents', 'source', 'source_id', 'recorded_at'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    public $timestamps = false;
}
