<?php

namespace App\Domains\Carangos\Models;

use App\Domains\Carangos\Support\CarCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class CarListing extends Model
{
    protected $fillable = [
        'slug', 'user_id', 'type', 'condition', 'car_brand_id', 'model', 'version', 'year_manufacture', 'year_model', 'km', 'fuel', 'transmission', 'body', 'color',
        'doors', 'engine_cc', 'plate', 'plate_hash', 'plate_final', 'title', 'description', 'price_cents', 'negotiable', 'accepts_trade', 'accepts_financing',
        'features', 'history', 'fipe_code', 'fipe_year', 'fipe_price_cents', 'fipe_month', 'fipe_reference', 'municipality_id', 'administrative_region_id', 'neighborhood', 'lat', 'lng', 'show_exact_location', 'status', 'review_reasons',
        'rejection_reason', 'published_at', 'expires_at', 'featured_until', 'cover_photo_id', 'views', 'leads_count',
    ];

    protected $hidden = ['plate', 'plate_hash'];

    protected function casts(): array
    {
        return [
            'plate' => 'encrypted', 'negotiable' => 'boolean', 'accepts_trade' => 'boolean', 'accepts_financing' => 'boolean', 'features' => 'array', 'history' => 'array',
            'review_reasons' => 'array', 'show_exact_location' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'published_at' => 'datetime', 'expires_at' => 'datetime', 'featured_until' => 'datetime',
        ];
    }

    public function brand(): BelongsTo
    {
        return $this->belongsTo(CarBrand::class, 'car_brand_id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(CarPhoto::class)->orderBy('position');
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(CarAdvertiser::class, 'user_id', 'user_id');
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

    public function makeSlug(): string
    {
        return Str::limit(Str::slug($this->title), 100, '') ?: 'veiculo';
    }

    /**
     * Ponto público do anúncio:
     * - revenda com link do Google Meu Negócio: o ponto exato da loja;
     * - particular que marcou "mostrar o local exato": o ponto marcado;
     * - os demais: área aproximada (~800 m); revenda conferida sem link fica sem ponto, como antes.
     */
    public function publicPoint(): ?array
    {
        $a = $this->relationLoaded('advertiser') ? $this->advertiser : $this->advertiser()->first();
        if ($a?->isDealer() && $a->store_lat !== null) {
            return ['lat' => $a->store_lat, 'lng' => $a->store_lng, 'exact' => true, 'store' => true];
        }
        if ($a?->verifiedDealer()) {
            return null;
        }
        if ($this->show_exact_location && $this->lat !== null && $this->lng !== null) {
            return ['lat' => $this->lat, 'lng' => $this->lng, 'exact' => true, 'store' => false];
        }
        $p = $this->approxPoint();

        return $p ? [...$p, 'exact' => false, 'store' => false] : null;
    }

    /** Área aproximada (~800 m, deslocamento fixo): o endereço de particular não aparece. */
    public function approxPoint(): ?array
    {
        if ($this->lat === null || $this->lng === null) {
            return null;
        }
        $r = (int) config('onibus.carangos.approximate_radius_m', 800);
        $h = crc32('carango:'.$this->id.':'.config('app.key'));
        $a = ($h % 360) * M_PI / 180;
        $d = $r * (0.4 + (($h >> 9) % 1000) / 1000 * 0.6);

        return ['lat' => round($this->lat + $d * cos($a) / 111_320, 4), 'lng' => round($this->lng + $d * sin($a) / (111_320 * cos(deg2rad($this->lat))), 4), 'radius_m' => $r];
    }

    public function cover(): ?CarPhoto
    {
        $photos = $this->relationLoaded('photos') ? $this->photos : $this->photos()->get();

        return $photos->firstWhere('id', $this->cover_photo_id) ?? $photos->firstWhere('status', 'ready');
    }

    public function card(): array
    {
        $adv = $this->relationLoaded('advertiser') ? $this->advertiser : null;

        return [
            'id' => $this->id,
            'url_path' => "/veiculo/{$this->slug}-{$this->id}",
            'title' => $this->title,
            'type' => $this->type,
            'condition' => $this->condition,
            'brand' => $this->brand?->name,
            'model' => $this->model,
            'version' => $this->version,
            'year_manufacture' => $this->year_manufacture,
            'year_model' => $this->year_model,
            'km' => $this->km,
            'fuel' => $this->fuel,
            'fuel_label' => CarCatalog::FUELS[$this->fuel] ?? $this->fuel,
            'transmission' => $this->transmission,
            'transmission_label' => CarCatalog::TRANSMISSIONS[$this->transmission] ?? null,
            'price_cents' => $this->price_cents,
            'fipe_price_cents' => $this->fipe_price_cents,
            'fipe_month' => $this->fipe_price_cents ? $this->fipe_month : null,
            'negotiable' => $this->negotiable,
            'accepts_trade' => $this->accepts_trade,
            'accepts_financing' => $this->accepts_financing,
            'neighborhood' => $this->neighborhood,
            'region' => $this->region?->name,
            'municipality' => $this->municipality?->name,
            'uf' => $this->municipality?->uf,
            'cover' => $this->cover()?->toApiArray(),
            'photos_count' => $this->photos->where('status', 'ready')->count(),
            'dealer' => $adv ? $adv->verifiedDealer() : null,
            'seller_name' => $adv?->display_name,
            'history_warnings' => array_values(array_intersect($this->history ?? [], CarCatalog::HISTORY_WARNINGS)),
            'featured' => (bool) $this->featured_until?->isFuture(),
            'published_at' => $this->published_at?->toIso8601String(),
        ];
    }
}
