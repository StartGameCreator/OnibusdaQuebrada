<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $table = 'bt_plans';

    protected $fillable = ['name', 'description', 'price_cents', 'highlight', 'active', 'position'];

    protected function casts(): array
    {
        return ['highlight' => 'boolean', 'active' => 'boolean'];
    }
}
