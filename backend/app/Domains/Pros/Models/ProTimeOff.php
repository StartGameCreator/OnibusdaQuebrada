<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

/** Folga / bloqueio na agenda. */
class ProTimeOff extends Model
{
    protected $table = 'pro_time_off';

    protected $fillable = ['pro_profile_id', 'starts_at', 'ends_at', 'note'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
