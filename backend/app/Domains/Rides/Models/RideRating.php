<?php

namespace App\Domains\Rides\Models;

use Illuminate\Database\Eloquent\Model;

class RideRating extends Model
{
    protected $fillable = ['ride_id', 'by', 'stars', 'tags', 'comment'];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }
}
