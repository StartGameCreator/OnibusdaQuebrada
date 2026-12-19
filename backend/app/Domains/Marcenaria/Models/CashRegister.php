<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Caixa (terminal) de uma filial. */
class CashRegister extends Model
{
    protected $table = 'mc_cash_registers';

    protected $fillable = ['workshop_id', 'branch_id', 'warehouse_id', 'name', 'code', 'active', 'mp_terminal_id'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
