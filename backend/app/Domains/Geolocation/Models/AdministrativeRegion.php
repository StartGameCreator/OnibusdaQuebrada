<?php

namespace App\Domains\Geolocation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdministrativeRegion extends Model
{
    protected $fillable = ['municipality_id', 'name', 'slug', 'code', 'is_active', 'center_lat', 'center_lng'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'center_lat' => 'float', 'center_lng' => 'float'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function neighborhoods(): HasMany
    {
        return $this->hasMany(Neighborhood::class);
    }
}
