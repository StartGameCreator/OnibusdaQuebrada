<?php

namespace App\Domains\Rides\Models;

use Illuminate\Database\Eloquent\Model;

class RideDriverDoc extends Model
{
    protected $fillable = ['ride_driver_id', 'ride_vehicle_id', 'kind', 'path', 'mime', 'valid_until', 'status', 'review_note'];

    protected $hidden = ['path'];

    protected function casts(): array
    {
        return ['valid_until' => 'date'];
    }
}
