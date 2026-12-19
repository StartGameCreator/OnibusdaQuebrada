<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Troca/devolução de itens de uma venda de balcão. ADR-075. */
class PosReturn extends Model
{
    protected $table = 'mc_pos_returns';

    public const UPDATED_AT = null;

    protected $fillable = ['workshop_id', 'sale_id', 'refund_to', 'amount_cents', 'reason', 'session_id', 'voucher_id', 'user_id', 'items', 'created_at'];

    protected function casts(): array
    {
        return ['items' => 'array', 'created_at' => 'datetime'];
    }
}
