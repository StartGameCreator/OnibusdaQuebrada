<?php

namespace App\Domains\Carangos\Models;

use App\Domains\Carangos\Support\EventCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CarEvent extends Model
{
    protected $fillable = [
        'slug', 'user_id', 'kind', 'title', 'summary', 'body', 'themes', 'starts_at', 'ends_at', 'venue', 'address', 'municipality_id', 'administrative_region_id',
        'lat', 'lng', 'free', 'entry_info', 'exhibitors_welcome', 'organizer', 'organizer_url', 'status', 'rejection_reason', 'cancel_reason', 'published_at',
        'featured_until', 'cover_photo_id', 'going_count', 'views',
    ];

    protected function casts(): array
    {
        return [
            'themes' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'published_at' => 'datetime', 'featured_until' => 'datetime',
            'free' => 'boolean', 'exhibitors_welcome' => 'boolean', 'lat' => 'float', 'lng' => 'float',
        ];
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CarEventPhoto::class)->orderBy('position');
    }

    public function updates(): HasMany
    {
        return $this->hasMany(CarEventUpdate::class)->orderByDesc('created_at');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    /** Publicados e cancelados aparecem (cancelado fica visível com aviso, para ninguém ir à toa). */
    public function scopeVisible(Builder $q): Builder
    {
        return $q->whereIn('status', ['published', 'cancelled']);
    }

    public function makeSlug(): string
    {
        return Str::limit(Str::slug($this->title), 100, '') ?: 'evento';
    }

    public function cover(): ?CarEventPhoto
    {
        $photos = $this->relationLoaded('photos') ? $this->photos : $this->photos()->get();

        return $photos->firstWhere('id', $this->cover_photo_id) ?? $photos->firstWhere('status', 'ready');
    }

    public function card(): array
    {
        return [
            'id' => $this->id,
            'url_path' => "/antigos/evento/{$this->slug}-{$this->id}",
            'kind' => $this->kind,
            'kind_label' => EventCatalog::KINDS[$this->kind] ?? $this->kind,
            'title' => $this->title,
            'summary' => $this->summary,
            'themes' => collect($this->themes ?? [])->map(fn ($t) => ['key' => $t, 'label' => EventCatalog::THEMES[$t] ?? $t])->values(),
            'starts_at' => $this->starts_at?->toIso8601String(),
            'ends_at' => $this->ends_at?->toIso8601String(),
            'venue' => $this->venue,
            'region' => $this->region?->name,
            'municipality' => $this->municipality?->name,
            'uf' => $this->municipality?->uf,
            'free' => $this->free,
            'entry_info' => $this->entry_info,
            'exhibitors_welcome' => $this->exhibitors_welcome,
            'organizer' => $this->organizer,
            'cover' => $this->cover()?->toApiArray(),
            'status' => $this->status,
            'cancel_reason' => $this->status === 'cancelled' ? $this->cancel_reason : null,
            'going_count' => $this->going_count,
            'featured' => (bool) $this->featured_until?->isFuture(),
            'past' => ($this->ends_at ?? $this->starts_at?->copy()->addHours(6))?->isPast() ?? false,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
