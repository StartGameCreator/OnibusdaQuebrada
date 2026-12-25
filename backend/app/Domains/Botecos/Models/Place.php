<?php

namespace App\Domains\Botecos\Models;

use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Estabelecimento do guia (ADR-100). */
class Place extends Model
{
    protected $table = 'bt_places';

    protected $fillable = ['owner_user_id', 'category_id', 'slug', 'name', 'legal_name', 'responsible_name', 'email', 'phone', 'whatsapp', 'about', 'municipality_id', 'administrative_region_id', 'neighborhood_id', 'neighborhood', 'address', 'zip', 'lat', 'lng', 'google_url', 'instagram', 'facebook', 'hours', 'payments', 'dine_in', 'pickup', 'delivery', 'delivery_info', 'logo_path', 'cover_path', 'status', 'review_note', 'submitted_at', 'published_at', 'plan_id', 'featured_until', 'featured_kind'];

    protected function casts(): array
    {
        return ['legal_name' => 'encrypted', 'responsible_name' => 'encrypted', 'email' => 'encrypted', 'hours' => 'array', 'payments' => 'array', 'dine_in' => 'boolean', 'pickup' => 'boolean', 'delivery' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'submitted_at' => 'datetime', 'published_at' => 'datetime', 'featured_until' => 'datetime'];
    }

    /** Dados do responsável nunca saem por descuido num toArray(). */
    protected $hidden = ['legal_name', 'responsible_name', 'email'];

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function photos(): HasMany
    {
        return $this->hasMany(PlacePhoto::class)->orderBy('position')->orderBy('id');
    }

    public function menu(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('position')->orderBy('id');
    }

    public function entries(): HasMany
    {
        return $this->hasMany(Entry::class);
    }

    public function isFeatured(): bool
    {
        return $this->featured_until !== null && $this->featured_until->isFuture();
    }
}
