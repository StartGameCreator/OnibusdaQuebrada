<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto da galeria da oficina. */
class Photo extends Model
{
    protected $table = 'me_photos';

    protected $fillable = ['workshop_id', 'kind', 'path', 'widths', 'placeholder', 'caption', 'is_main', 'hidden', 'position'];

    protected function casts(): array
    {
        return ['widths' => 'array', 'is_main' => 'boolean', 'hidden' => 'boolean'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }
}
