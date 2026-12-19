<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

/** Janela semanal de atendimento (agenda). */
class ProAvailability extends Model
{
    protected $table = 'pro_availability';

    public $timestamps = false;

    protected $fillable = ['pro_profile_id', 'weekday', 'start_time', 'end_time'];
}
