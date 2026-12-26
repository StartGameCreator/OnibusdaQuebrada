<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;

/** Endereço de um vídeo e os direitos de exibição. Nunca o arquivo. */
class TvMedia extends Model
{
    protected $table = 'tv_media';

    protected $fillable = ['provider', 'ref', 'ref_hash', 'duration_seconds', 'owner_name', 'rights', 'origin', 'rights_note', 'rights_until', 'created_by'];

    protected function casts(): array
    {
        return ['duration_seconds' => 'integer', 'rights_until' => 'date'];
    }
}
