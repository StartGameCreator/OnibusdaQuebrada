<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Transmissão ao vivo de uma fonte externa (YouTube ou HLS). */
class TvStream extends Model
{
    protected $table = 'tv_streams';

    protected $fillable = ['title', 'description', 'category_id', 'program_id', 'provider', 'ref', 'cover_path', 'rating', 'owner_name', 'rights', 'rights_note', 'starts_at', 'ends_at', 'status', 'signal', 'fails', 'checked_at', 'live_at', 'ended_at', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'checked_at' => 'datetime', 'live_at' => 'datetime', 'ended_at' => 'datetime', 'fails' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TvCategory::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }

    /** Ao vivo de verdade: alguém da equipe pôs no ar e a última conferência do sinal não falhou. */
    public function scopeOnAir(Builder $q): Builder
    {
        return $q->where('status', 'live')->where(fn ($x) => $x->whereNull('signal')->orWhere('signal', '!=', 'none'));
    }

    public function isOnAir(): bool
    {
        return $this->status === 'live' && $this->signal !== 'none';
    }
}
