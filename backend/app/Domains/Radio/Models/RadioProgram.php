<?php

namespace App\Domains\Radio\Models;

use Illuminate\Database\Eloquent\Model;

class RadioProgram extends Model
{
    protected $fillable = ['radio_station_id', 'name', 'host', 'weekday', 'starts_at', 'ends_at', 'description'];

    protected function casts(): array
    {
        return ['weekday' => 'integer'];
    }
}
