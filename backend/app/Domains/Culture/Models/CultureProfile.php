<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CultureProfile extends Model
{
    protected $fillable = [
        'user_id', 'slug', 'kind', 'segment', 'segments', 'occupations', 'name', 'headline', 'bio', 'tags', 'members', 'since_year', 'municipality_id', 'administrative_region_id', 'available_for_hire',
        'fee_from_cents', 'fee_to_cents', 'fee_notes', 'lat', 'lng', 'geo_source', 'geo_consent_at', 'avatar_media_id', 'cover_media_id', 'status', 'suspended_reason', 'verified_at', 'followers_count', 'posts_count', 'views',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'segments' => 'array', 'occupations' => 'array', 'members' => 'array', 'available_for_hire' => 'boolean', 'verified_at' => 'datetime', 'geo_consent_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];
    }

    public function links(): HasMany
    {
        return $this->hasMany(CultureLink::class)->orderBy('position');
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(CultureMember::class, 'user_id', 'user_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(CultureMedia::class, 'avatar_media_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(CultureMedia::class, 'cover_media_id');
    }

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('status', 'active');
    }

    public function performer(): bool
    {
        return (bool) array_intersect([$this->kind, ...($this->occupations ?? [])], CultureCatalog::PERFORMERS);
    }

    /** Cachê e orçamento só para artista maior de idade que faz show e marcou "aceito convites". */
    public function hireable(): bool
    {
        return $this->available_for_hire && $this->performer() && (bool) $this->member?->adult();
    }

    public function card(): array
    {
        $hire = $this->hireable();

        return [
            'id' => $this->id,
            'user_id' => $this->user_id,
            'slug' => $this->slug,
            'url_path' => "/@{$this->slug}",
            'kind' => $this->kind,
            'kind_label' => CultureCatalog::KINDS[$this->kind] ?? $this->kind,
            'segment' => $this->segment,
            'segment_label' => CultureCatalog::SEGMENTS[$this->segment] ?? null,
            'segments' => collect($this->segments ?? [])->map(fn ($k) => ['key' => $k, 'label' => CultureCatalog::SEGMENTS[$k] ?? $k])->values(),
            'occupations' => collect($this->occupations ?? [])->map(fn ($k) => ['key' => $k, 'label' => CultureCatalog::KINDS[$k] ?? $k])->values(),
            'name' => $this->name,
            'headline' => $this->headline,
            'tags' => collect($this->tags ?? [])->map(fn ($t) => ['key' => $t, 'label' => CultureCatalog::TAGS[$t] ?? $t])->values(),
            'region' => $this->region?->name,
            'municipality' => $this->municipality?->name,
            'uf' => $this->municipality?->uf,
            'avatar' => $this->avatar?->status === 'ready' ? $this->avatar->toApiArray() : null,
            'cover' => $this->cover?->status === 'ready' ? $this->cover->toApiArray() : null,
            'verified' => (bool) $this->verified_at,
            'hireable' => $hire,
            'fee_from_cents' => $hire ? $this->fee_from_cents : null,
            'fee_to_cents' => $hire ? $this->fee_to_cents : null,
            'followers_count' => $this->followers_count,
            'platforms' => $this->relationLoaded('links') ? $this->links->pluck('platform')->unique()->values() : [],
        ];
    }
}
