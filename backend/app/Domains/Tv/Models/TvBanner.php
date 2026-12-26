<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Destaque grande da página inicial. */
class TvBanner extends Model
{
    protected $table = 'tv_banners';

    protected $fillable = ['title', 'subtitle', 'image_path', 'program_id', 'starts_at', 'ends_at', 'active', 'position'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(TvProgram::class);
    }

    public function scopeShowing(Builder $q): Builder
    {
        return $q->where('active', true)->whereNotNull('image_path')->where(fn ($x) => $x->whereNull('starts_at')->orWhere('starts_at', '<=', now()))->where(fn ($x) => $x->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }
}
