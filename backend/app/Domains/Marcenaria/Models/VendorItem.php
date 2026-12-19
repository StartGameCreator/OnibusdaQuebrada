<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Código do item no fornecedor → item do catálogo (para ler a NF-e sozinho da próxima vez). */
class VendorItem extends Model
{
    protected $table = 'mc_vendor_items';

    protected $fillable = ['vendor_id', 'vendor_code', 'item_type', 'item_id', 'conversion'];

    protected function casts(): array
    {
        return ['conversion' => 'float'];
    }
}
