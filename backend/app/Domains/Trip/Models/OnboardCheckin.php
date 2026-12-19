<?php

namespace App\Domains\Trip\Models;

use Illuminate\Database\Eloquent\Model;

class OnboardCheckin extends Model
{
    protected $fillable = ['operational_session_id', 'vehicle_id', 'device_hash', 'expires_at'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
