<?php

namespace App\Domains\Rides\Models;

use Illuminate\Database\Eloquent\Model;

class RideMessage extends Model
{
    public $timestamps = false;

    protected $fillable = ['ride_id', 'user_id', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
