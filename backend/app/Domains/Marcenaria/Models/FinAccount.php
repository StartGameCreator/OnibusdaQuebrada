<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta bancária, caixa ou carteira (saldo = inicial + movimentos). */
class FinAccount extends Model
{
    protected $table = 'mc_fin_accounts';

    protected $fillable = ['workshop_id', 'kind', 'name', 'bank_code', 'number_masked', 'opening_balance_cents', 'opening_on', 'active'];

    protected function casts(): array
    {
        return ['opening_on' => 'date', 'active' => 'boolean'];
    }
}
