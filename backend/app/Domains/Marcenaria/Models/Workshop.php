<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/** Marcenaria / profissional = tenant (ADR-063). */
class Workshop extends Model
{
    use SoftDeletes;

    protected $table = 'mc_workshops';

    protected $fillable = ['module_overrides', 'pos_settings', 
        'owner_user_id', 'kind', 'slug', 'trade_name', 'legal_name', 'document_type', 'document', 'document_masked', 'tagline', 'about', 'logo_media_id', 'cover_media_id',
        'phone', 'whatsapp', 'public_email', 'website', 'instagram', 'municipality_id', 'neighborhood', 'address', 'lat', 'lng', 'service_radius_km', 'service_municipalities',
        'avg_production_days', 'price_from_cents', 'warranty_policy', 'payment_terms', 'accepting_orders', 'next_available_on', 'status', 'review_note', 'verified_at',
        'featured_until', 'plan_slug', 'plan_expires_at', 'plan_requested_slug', 'rating_avg', 'rating_count', 'contracts_count', 'views',
    ];

    protected $hidden = ['document', 'phone', 'whatsapp', 'address'];

    protected function casts(): array
    {
        return ['plan_expires_at' => 'datetime', 
            'document' => 'encrypted', 'phone' => 'encrypted', 'whatsapp' => 'encrypted', 'address' => 'encrypted',
            'service_municipalities' => 'array', 'module_overrides' => 'array', 'pos_settings' => 'array', 'accepting_orders' => 'boolean', 'next_available_on' => 'date', 'verified_at' => 'datetime', 'featured_until' => 'datetime',
            'lat' => 'float', 'lng' => 'float', 'rating_avg' => 'float',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function specialties(): BelongsToMany
    {
        return $this->belongsToMany(Specialty::class, 'mc_workshop_specialty', 'workshop_id', 'specialty_id');
    }

    public function members(): HasMany
    {
        return $this->hasMany(WorkshopMember::class, 'workshop_id');
    }

    public function offerings(): HasMany
    {
        return $this->hasMany(Offering::class, 'workshop_id');
    }

    public function portfolios(): HasMany
    {
        return $this->hasMany(Portfolio::class, 'workshop_id');
    }

    public function logo(): BelongsTo
    {
        return $this->belongsTo(PortfolioMedia::class, 'logo_media_id');
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(PortfolioMedia::class, 'cover_media_id');
    }

    public function availability(): HasMany
    {
        return $this->hasMany(Availability::class, 'workshop_id');
    }

    public function isPublic(): bool
    {
        return $this->status === 'active';
    }

    public function featured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }

    public function scopePublic($q)
    {
        return $q->where('status', 'active');
    }

    /** Cartão da busca. */
    public function card(?float $km = null): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'kind' => $this->kind, 'kind_label' => McCatalog::WORKSHOP_KINDS[$this->kind] ?? $this->kind,
            'trade_name' => $this->trade_name, 'tagline' => $this->tagline,
            'logo' => $this->logo?->toApiArray(), 'cover' => $this->cover?->toApiArray(),
            'city' => $this->municipality ? ['id' => $this->municipality->id, 'name' => $this->municipality->name, 'uf' => $this->municipality->uf] : null,
            'neighborhood' => $this->neighborhood, 'distance_km' => $km !== null ? round($km, 1) : null,
            'specialties' => $this->relationLoaded('specialties') ? $this->specialties->map(fn ($s) => ['slug' => $s->slug, 'name' => $s->name])->values() : [],
            'rating' => round($this->rating_avg, 2), 'ratings' => $this->rating_count, 'contracts' => $this->contracts_count,
            'avg_production_days' => $this->avg_production_days, 'price_from_cents' => $this->price_from_cents,
            'accepting_orders' => $this->accepting_orders, 'next_available_on' => $this->next_available_on?->toDateString(),
            'verified' => $this->verified_at !== null, 'featured' => $this->featured(),
        ];
    }
}
