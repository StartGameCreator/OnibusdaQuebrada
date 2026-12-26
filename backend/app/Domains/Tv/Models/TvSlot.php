<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Item da grade de programação. */
class TvSlot extends Model
{
    protected $table = 'tv_slots';

    protected $fillable = ['starts_at', 'ends_at', 'program_id', 'episode_id', 'category_id', 'title', 'description', 'cancelled', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled' => 'boolean'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(TvEpisode::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TvCategory::class);
    }
}
