<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;

/** Apresentador ou participante. Não é conta do sistema. */
class TvPerson extends Model
{
    protected $table = 'tv_people';

    protected $fillable = ['name', 'bio', 'photo_path'];
}
