<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Contagem de inventário de um depósito. */
class StockCount extends Model
{
    protected $table = 'mc_stock_counts';

    protected $fillable = ['workshop_id', 'warehouse_id', 'status', 'note', 'opened_by', 'closed_by', 'closed_at'];

    protected function casts(): array
    {
        return ['closed_at' => 'datetime'];
    }
}
