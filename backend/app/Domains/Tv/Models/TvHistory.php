<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Onde a pessoa parou em cada vídeo (só de quem entrou com a conta). */
class TvHistory extends Model
{
    protected $table = 'tv_history';

    public $timestamps = false;

    protected $fillable = ['user_id', 'episode_id', 'position_seconds', 'duration_seconds', 'watched_at'];

    protected function casts(): array
    {
        return ['watched_at' => 'datetime', 'position_seconds' => 'integer', 'duration_seconds' => 'integer'];
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(TvEpisode::class);
    }
}
