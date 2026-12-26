<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'dl_plans';

    protected $fillable = ['name', 'description', 'monthly_cents', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'monthly_cents' => 'integer'];
    }
}
