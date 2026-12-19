<?php

namespace App\Domains\Passenger\Models;

use Illuminate\Database\Eloquent\Model;

/** Linha ou ponto favorito de um aparelho (anônimo). */
class Favorite extends Model
{
    protected $fillable = ['device_hash', 'type', 'ref_id', 'transit_line_id'];

    protected $hidden = ['device_hash'];
}
