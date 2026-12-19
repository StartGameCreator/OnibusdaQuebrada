<?php

namespace App\Domains\Radio\Models;

use Illuminate\Database\Eloquent\Model;

class RadioHealthEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['radio_station_id', 'event', 'detail', 'user_id'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
