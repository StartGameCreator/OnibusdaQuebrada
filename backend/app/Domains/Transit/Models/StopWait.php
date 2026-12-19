<?php

namespace App\Domains\Transit\Models;

use Illuminate\Database\Eloquent\Model;

/** Aguardo anônimo de passageiro num ponto. Exposto apenas como contagem agregada. */
class StopWait extends Model
{
    protected $fillable = ['bus_stop_id', 'transit_line_id', 'device_hash', 'expires_at'];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }
}
