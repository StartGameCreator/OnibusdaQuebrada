<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Movimento de conta (imutável; estorno = movimento oposto). */
class FinMovement extends Model
{
    protected $table = 'mc_fin_movements';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'account_id', 'transaction_id', 'transfer_group', 'direction', 'amount_cents', 'principal_cents', 'interest_cents', 'discount_cents', 'on', 'description', 'reversal_of_id', 'reversed', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['on' => 'date', 'reversed' => 'boolean', 'created_at' => 'datetime'];
    }
}
