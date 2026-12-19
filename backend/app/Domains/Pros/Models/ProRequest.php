<?php

namespace App\Domains\Pros\Models;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Pros\Support\ProCatalog;
use App\Domains\Pros\Support\ProGeo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class ProRequest extends Model
{
    protected $fillable = ['user_id', 'pro_category_id', 'target_profile_id', 'title', 'description', 'answers', 'municipality_id', 'administrative_region_id', 'neighborhood', 'lat', 'lng', 'urgency', 'budget_cents',
        'remote_ok', 'status', 'max_quotes', 'quotes_count', 'notified_count', 'hired_quote_id', 'expires_at', 'closed_at'];

    protected function casts(): array
    {
        return ['answers' => 'array', 'remote_ok' => 'boolean', 'expires_at' => 'datetime', 'closed_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProCategory::class, 'pro_category_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function quotes(): HasMany
    {
        return $this->hasMany(ProQuote::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ProMedia::class, 'owner_id')->where('owner_type', 'request')->orderBy('position');
    }

    protected $hidden = ['lat', 'lng'];

    public function geoPoint(): ?array
    {
        return ProGeo::point($this->lat, $this->lng, $this->municipality);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && $this->expires_at->isFuture() && $this->quotes_count < $this->max_quotes;
    }

    /** O que o profissional vê antes de responder: sem sobrenome nem contato do cliente. */
    public function leadCard(): array
    {
        $first = Str::of((string) $this->user?->name)->trim()->explode(' ')->first();

        return [
            'id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'answers' => $this->answers ?? [],
            'category' => $this->category?->name, 'category_id' => $this->pro_category_id, 'client_first_name' => $first ?: 'Cliente',
            'municipality' => $this->municipality?->name, 'uf' => $this->municipality?->uf, 'region' => $this->region?->name, 'neighborhood' => $this->neighborhood,
            'urgency' => $this->urgency, 'urgency_label' => ProCatalog::URGENCY[$this->urgency] ?? $this->urgency, 'budget_cents' => $this->budget_cents, 'remote_ok' => $this->remote_ok,
            'quotes_count' => $this->quotes_count, 'max_quotes' => $this->max_quotes, 'status' => $this->status, 'direct' => (bool) $this->target_profile_id,
            'photos' => $this->relationLoaded('photos') ? $this->photos->where('status', 'ready')->map->toApiArray()->values() : [],
            'created_at' => $this->created_at?->toIso8601String(), 'expires_at' => $this->expires_at?->toIso8601String(),
        ];
    }
}
