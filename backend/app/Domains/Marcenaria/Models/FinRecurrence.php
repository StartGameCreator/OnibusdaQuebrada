<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Receita ou despesa recorrente. */
class FinRecurrence extends Model
{
    protected $table = 'mc_fin_recurrences';

    protected $fillable = ['workshop_id', 'kind', 'description', 'amount_cents', 'chart_account_id', 'cost_center_id', 'counterparty', 'frequency', 'next_on', 'ends_on', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['next_on' => 'date', 'ends_on' => 'date', 'active' => 'boolean'];
    }
}
