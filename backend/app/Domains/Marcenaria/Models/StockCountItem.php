<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Linha da contagem: saldo esperado (foto na abertura) e contado. */
class StockCountItem extends Model
{
    protected $table = 'mc_stock_count_items';

    protected $fillable = ['count_id', 'inventory_id', 'expected', 'counted'];

    protected function casts(): array
    {
        return ['expected' => 'float', 'counted' => 'float'];
    }

    public $timestamps = false;
}
