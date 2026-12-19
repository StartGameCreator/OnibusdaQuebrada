<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Portfolio extends Model
{
    protected $table = 'mc_portfolios';

    protected $fillable = ['workshop_id', 'title', 'category', 'environment', 'description', 'materials', 'year', 'cover_media_id', 'featured', 'position', 'status'];

    protected function casts(): array
    {
        return ['featured' => 'boolean'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(PortfolioMedia::class, 'portfolio_id')->orderBy('position');
    }

    public function toApiArray(): array
    {
        $media = $this->relationLoaded('media') ? $this->media->filter(fn ($m) => $m->status === 'ready')->values() : collect();

        return [
            'id' => $this->id, 'title' => $this->title, 'category' => $this->category, 'category_label' => McCatalog::FURNITURE[$this->category] ?? $this->category,
            'environment' => $this->environment, 'description' => $this->description, 'materials' => $this->materials, 'year' => $this->year,
            'featured' => $this->featured, 'status' => $this->status, 'position' => $this->position,
            'cover' => ($media->firstWhere('id', $this->cover_media_id) ?? $media->firstWhere('kind', 'photo'))?->toApiArray(),
            'media' => $media->map->toApiArray()->values(),
        ];
    }
}
