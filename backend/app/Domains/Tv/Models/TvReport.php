<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Denúncia ou pedido de remoção. Texto e contato criptografados. */
class TvReport extends Model
{
    protected $table = 'tv_reports';

    protected $fillable = ['kind', 'reason', 'note', 'contact', 'program_id', 'episode_id', 'stream_id', 'snapshot', 'status', 'decision_note', 'decided_by', 'decided_at'];

    protected function casts(): array
    {
        return ['note' => 'encrypted', 'contact' => 'encrypted', 'decided_at' => 'datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }

    public function episode(): BelongsTo
    {
        return $this->belongsTo(TvEpisode::class);
    }

    public function stream(): BelongsTo
    {
        return $this->belongsTo(TvStream::class);
    }
}
