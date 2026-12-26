<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Vídeo do YouTube: só a identificação é guardada, nunca HTML. */
class Video extends Model
{
    protected $table = 'me_videos';

    protected $fillable = ['workshop_id', 'youtube_id', 'vertical', 'title', 'description', 'kind', 'is_main', 'hidden', 'position'];

    protected function casts(): array
    {
        return ['vertical' => 'boolean', 'is_main' => 'boolean', 'hidden' => 'boolean'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }
}
