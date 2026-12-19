<?php

namespace App\Domains\Gambiras\Models;

use App\Domains\Gambiras\Support\ListingRules;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class GambiraListing extends Model
{
    protected $fillable = [
        'slug', 'user_id', 'gambira_category_id', 'deal', 'title', 'description', 'price_cents', 'negotiable', 'accepts_trade', 'trade_wishes', 'condition', 'delivery',
        'municipality_id', 'administrative_region_id', 'neighborhood', 'lat', 'lng', 'status', 'review_reasons', 'removed_reason',
        'published_at', 'bumped_at', 'expires_at', 'featured_until', 'cover_photo_id', 'views', 'chats_count',
    ];

    protected function casts(): array
    {
        return [
            'negotiable' => 'boolean', 'accepts_trade' => 'boolean', 'delivery' => 'array', 'review_reasons' => 'array', 'lat' => 'float', 'lng' => 'float',
            'published_at' => 'datetime', 'bumped_at' => 'datetime', 'expires_at' => 'datetime', 'featured_until' => 'datetime',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(GambiraCategory::class, 'gambira_category_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(GambiraPhoto::class)->orderBy('position');
    }

    public function seller(): BelongsTo
    {
        return $this->belongsTo(GambiraProfile::class, 'user_id', 'user_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function scopeVisible(Builder $q): Builder
    {
        return $q->where('status', 'active')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function makeSlug(): string
    {
        return Str::limit(Str::slug($this->title), 100, '') ?: 'anuncio';
    }

    /** Ponto aproximado (~500 m, deslocamento fixo): o endereço do vendedor nunca aparece. */
    public function approxPoint(): ?array
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }
        $r = (int) config('onibus.gambiras.approximate_radius_m', 500);
        $h = crc32('gambira:'.$this->id.':'.config('app.key'));
        $a = ($h % 360) * M_PI / 180;
        $d = $r * (0.4 + (($h >> 9) % 1000) / 1000 * 0.6);

        return ['lat' => round($this->lat + $d * cos($a) / 111_320, 4), 'lng' => round($this->lng + $d * sin($a) / (111_320 * cos(deg2rad($this->lat))), 4), 'radius_m' => $r];
    }

    public function cover(): ?GambiraPhoto
    {
        $photos = $this->relationLoaded('photos') ? $this->photos : $this->photos()->get();

        return $photos->firstWhere('id', $this->cover_photo_id) ?? $photos->firstWhere('status', 'ready');
    }

    public function card(): array
    {
        return [
            'id' => $this->id,
            'url_path' => "/anuncio/{$this->slug}-{$this->id}",
            'title' => $this->title,
            'deal' => $this->deal,
            'deal_label' => ListingRules::DEALS[$this->deal] ?? $this->deal,
            'price_cents' => $this->price_cents,
            'negotiable' => $this->negotiable,
            'accepts_trade' => $this->accepts_trade || $this->deal === 'trade',
            'condition' => $this->condition,
            'condition_label' => ListingRules::CONDITIONS[$this->condition] ?? null,
            'category' => $this->category ? ['slug' => $this->category->slug, 'name' => $this->category->name, 'icon' => $this->category->icon] : null,
            'neighborhood' => $this->neighborhood,
            'region' => $this->region?->name,
            'municipality' => $this->municipality?->name,
            'uf' => $this->municipality?->uf,
            'cover' => $this->cover()?->toApiArray(),
            'photos_count' => $this->photos->where('status', 'ready')->count(),
            'delivery' => $this->delivery ?? [],
            'featured' => (bool) $this->featured_until?->isFuture(),
            'published_at' => ($this->bumped_at ?? $this->published_at)?->toIso8601String(),
        ];
    }
}
