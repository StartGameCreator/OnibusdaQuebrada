<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Centro de custo. */
class CostCenter extends Model
{
    protected $table = 'mc_cost_centers';

    protected $fillable = ['workshop_id', 'code', 'name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
