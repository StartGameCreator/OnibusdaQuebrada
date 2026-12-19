<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Movimento do caixa (abertura, venda, sangria, suprimento, troco, transferência…). Imutável. */
class CashMovement extends Model
{
    protected $table = 'mc_cash_movements';

    public const UPDATED_AT = null;

    protected $fillable = ['workshop_id', 'session_id', 'kind', 'method', 'amount_cents', 'user_id', 'sale_id', 'related_session_id', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
