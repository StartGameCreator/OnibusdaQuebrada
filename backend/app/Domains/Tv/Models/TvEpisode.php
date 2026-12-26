<?php

namespace App\Domains\Tv\Models;

use App\Domains\Tv\Support\TvApp;
use App\Domains\Tv\Support\TvSettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Vídeo de um programa: o único do programa avulso ou um episódio da série. */
class TvEpisode extends Model
{
    use SoftDeletes;

    protected $table = 'tv_episodes';

    protected $fillable = ['program_id', 'season_id', 'media_id', 'slug', 'number', 'title', 'description', 'cover_path', 'status', 'publish_at', 'position', 'created_by'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'number' => 'integer', 'position' => 'integer'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }

    public function season(): BelongsTo
    {
        return $this->belongsTo(TvSeason::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(TvMedia::class);
    }

    /** No ar para o público: publicado e com a data de publicação já alcançada. */
    public function scopeLive(Builder $q): Builder
    {
        return $q->where($this->qualifyColumn('status'), 'published')->where(fn ($x) => $x->whereNull($this->qualifyColumn('publish_at'))->orWhere($this->qualifyColumn('publish_at'), '<=', now()));
    }

    public function isLive(): bool
    {
        return $this->status === 'published' && (! $this->publish_at || $this->publish_at->lte(now()));
    }

    /** Vídeo que o público pode abrir: no ar, com mídia e dentro do prazo do direito de exibição. */
    public function scopePlayable(Builder $q): Builder
    {
        return $q->live()->whereHas('media', fn ($m) => $m->where(fn ($x) => $x->whereNull('rights_until')->orWhere('rights_until', '>=', TvSettings::today()))->when(TvApp::active(), fn ($x) => $x->whereIn('provider', TvApp::PROVIDERS)));
    }
}
