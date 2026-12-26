<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Temporada de um programa em série. */
class TvSeason extends Model
{
    protected $table = 'tv_seasons';

    protected $fillable = ['program_id', 'number', 'title'];

    protected function casts(): array
    {
        return ['number' => 'integer'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }
}
