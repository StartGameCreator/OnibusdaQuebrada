<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Bonificação ou comissão do colaborador (vira conta a pagar quando lançada). */
class EmployeeBonus extends Model
{
    protected $table = 'mc_employee_bonuses';

    protected $fillable = ['workshop_id', 'employee_id', 'kind', 'description', 'amount_cents', 'month', 'status', 'transaction_id', 'created_by', 'approved_by'];

    protected function casts(): array
    {
        return [];
    }
}
