<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'mc_plans';

    protected $fillable = ['modules', 'slug', 'name', 'description', 'price_cents', 'interval', 'features', 'limits', 'active', 'position'];

    protected function casts(): array
    {
        return ['features' => 'array', 'limits' => 'array', 'modules' => 'array', 'active' => 'boolean'];
    }
}
