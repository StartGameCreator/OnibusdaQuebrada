<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Offering extends Model
{
    protected $table = 'mc_services';

    protected $fillable = ['workshop_id', 'name', 'description', 'price_from_cents', 'unit', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
