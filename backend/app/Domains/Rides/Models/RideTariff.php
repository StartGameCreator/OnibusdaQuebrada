<?php

namespace App\Domains\Rides\Models;

use Illuminate\Database\Eloquent\Model;

class RideTariff extends Model
{
    protected $fillable = ['ride_driver_id', 'category', 'base_cents', 'per_km_cents', 'per_min_cents', 'min_cents', 'helper_cents', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
