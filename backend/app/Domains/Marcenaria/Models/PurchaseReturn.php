<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Devolução ao fornecedor (sai do estoque e vira crédito a receber). */
class PurchaseReturn extends Model
{
    protected $table = 'mc_purchase_returns';

    public const UPDATED_AT = null;

    protected $fillable = ['workshop_id', 'receipt_id', 'amount_cents', 'reason', 'items', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['items' => 'array', 'created_at' => 'datetime'];
    }
}
