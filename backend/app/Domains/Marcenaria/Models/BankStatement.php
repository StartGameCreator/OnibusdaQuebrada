<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Extrato importado (OFX, CSV, Mercado Pago). */
class BankStatement extends Model
{
    protected $table = 'mc_bank_statements';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'account_id', 'source', 'filename', 'from_on', 'to_on', 'lines', 'duplicates', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['from_on' => 'date', 'to_on' => 'date', 'created_at' => 'datetime'];
    }
}
