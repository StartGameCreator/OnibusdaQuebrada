<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta do plano de contas gerencial (grupo do DRE). */
class ChartAccount extends Model
{
    protected $table = 'mc_chart_accounts';

    protected $fillable = ['workshop_id', 'code', 'name', 'dre_group', 'legacy_category', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
