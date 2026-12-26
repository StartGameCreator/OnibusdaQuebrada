<?php

namespace App\Domains\Tv\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Programa da TV: avulso (um vídeo) ou série (temporadas e episódios). */
class TvProgram extends Model
{
    use SoftDeletes;

    protected $table = 'tv_programs';

    protected $fillable = ['category_id', 'subcategory_id', 'slug', 'title', 'subtitle', 'description', 'kind', 'rating', 'status', 'publish_at', 'featured', 'position', 'cover_path', 'banner_path', 'sponsor_name', 'review_note', 'submitted_at', 'suggested_at', 'suggestion_note', 'created_by', 'reviewed_by'];

    protected function casts(): array
    {
        return ['publish_at' => 'datetime', 'submitted_at' => 'datetime', 'suggested_at' => 'datetime', 'featured' => 'boolean', 'position' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TvCategory::class);
    }

    public function subcategory(): BelongsTo
    {
        return $this->belongsTo(TvCategory::class);
    }

    public function episodes(): HasMany
    {
        return $this->hasMany(TvEpisode::class, 'program_id');
    }

    public function seasons(): HasMany
    {
        return $this->hasMany(TvSeason::class, 'program_id');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(TvSlot::class, 'program_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function people(): BelongsToMany
    {
        return $this->belongsToMany(TvPerson::class, 'tv_program_people', 'program_id', 'person_id')->withPivot('role', 'position')->orderBy('tv_program_people.position');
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

    /** Tem ao menos um vídeo no ar: programa sem vídeo não aparece nas fileiras. */
    public function scopePlayable(Builder $q): Builder
    {
        return $q->whereHas('episodes', fn ($e) => $e->playable());
    }
}
