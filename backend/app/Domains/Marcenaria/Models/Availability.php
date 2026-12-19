<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Availability extends Model
{
    protected $table = 'mc_availability';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'weekday', 'start_time', 'end_time', 'slot_minutes'];
}
