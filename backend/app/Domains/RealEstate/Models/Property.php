<?php

namespace App\Domains\RealEstate\Models;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\RealEstate\Support\Catalog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Property extends Model
{
    protected $fillable = [
        'slug', 'user_id', 'purpose', 'type', 'title', 'description', 'price_cents', 'condo_fee_cents', 'iptu_cents',
        'area_m2', 'land_area_m2', 'bedrooms', 'suites', 'bathrooms', 'parking', 'furnished', 'pets', 'accepts_financing', 'amenities',
        'municipality_id', 'administrative_region_id', 'neighborhood', 'street', 'number', 'complement', 'postal_code', 'lat', 'lng',
        'show_exact_location', 'status', 'rejection_reason', 'closed_reason', 'submitted_at', 'published_at', 'expires_at', 'featured_until',
        'views', 'leads_count', 'cover_photo_id',
    ];

    protected function casts(): array
    {
        return [
            'amenities' => 'array', 'furnished' => 'boolean', 'pets' => 'boolean', 'accepts_financing' => 'boolean', 'show_exact_location' => 'boolean',
            'lat' => 'float', 'lng' => 'float', 'submitted_at' => 'datetime', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'featured_until' => 'datetime',
        ];
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PropertyPhoto::class)->orderBy('position');
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(PropertyAdvertiser::class, 'user_id', 'user_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function scopePublished(Builder $q): Builder
    {
        return $q->where('status', 'published')->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function isFeatured(): bool
    {
        return (bool) $this->featured_until?->isFuture();
    }

    public function makeSlug(): string
    {
        $type = Catalog::TYPES[$this->type] ?? 'imovel';
        $where = $this->neighborhood ?: ($this->region?->name ?? $this->municipality?->name ?? '');

        return Str::limit(Str::slug("$type {$this->bedrooms} quartos ".($this->purpose === 'rent' ? 'aluguel' : 'venda')." $where"), 120, '');
    }

    /**
     * Ponto mostrado no mapa. Sem permissão do anunciante, um ponto deslocado de forma fixa
     * (mesmo deslocamento sempre, calculado do id) dentro de ~300 m — não revela o endereço.
     */
    public function mapPoint(): ?array
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }
        if ($this->show_exact_location) {
            return ['lat' => round($this->lat, 6), 'lng' => round($this->lng, 6), 'exact' => true];
        }
        $r = (int) config('onibus.realestate.approximate_radius_m', 300);
        $h = crc32('imovel:'.$this->id.':'.config('app.key'));
        $angle = ($h % 360) * M_PI / 180;
        $dist = ($r * 0.4) + (($h >> 9) % 1000) / 1000 * ($r * 0.6);
        $dLat = ($dist * cos($angle)) / 111_320;
        $dLng = ($dist * sin($angle)) / (111_320 * cos(deg2rad($this->lat)));

        return ['lat' => round($this->lat + $dLat, 4), 'lng' => round($this->lng + $dLng, 4), 'exact' => false, 'radius_m' => $r];
    }

    public function cover(): ?PropertyPhoto
    {
        $photos = $this->relationLoaded('photos') ? $this->photos : $this->photos()->get();

        return $photos->firstWhere('id', $this->cover_photo_id) ?? $photos->firstWhere('status', 'ready');
    }

    /** Cartão para listas e mapa. */
    public function card(): array
    {
        $cover = $this->cover();

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'url_path' => "/imovel/{$this->slug}-{$this->id}",
            'purpose' => $this->purpose,
            'type' => $this->type,
            'type_label' => Catalog::TYPES[$this->type] ?? $this->type,
            'title' => $this->title,
            'price_cents' => (int) $this->price_cents,
            'condo_fee_cents' => $this->condo_fee_cents,
            'area_m2' => $this->area_m2,
            'bedrooms' => $this->bedrooms,
            'suites' => $this->suites,
            'bathrooms' => $this->bathrooms,
            'parking' => $this->parking,
            'neighborhood' => $this->neighborhood,
            'region' => $this->region?->name,
            'municipality' => $this->municipality?->name,
            'uf' => $this->municipality?->uf,
            'featured' => $this->isFeatured(),
            'photos' => $this->photos->where('status', 'ready')->sortBy(fn ($p) => $p->id === $this->cover_photo_id ? -1 : $p->position)->take(5)->map->toApiArray()->values(),
            'photos_count' => $this->photos->where('status', 'ready')->count(),
            'cover' => $cover?->toApiArray(),
            'point' => $this->mapPoint(),
            'advertiser_kind' => $this->advertiser?->kind,
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
