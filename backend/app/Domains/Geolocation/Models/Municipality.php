<?php

namespace App\Domains\Geolocation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Municipality extends Model
{
    protected $fillable = [
        'state_id', 'uf', 'name', 'slug', 'ibge_code', 'is_federal_district', 'is_active', 'center_lat', 'center_lng',
    ];

    protected function casts(): array
    {
        return [
            'is_federal_district' => 'boolean',
            'is_active' => 'boolean',
            'center_lat' => 'float',
            'center_lng' => 'float',
        ];
    }

    /** Mantém `uf` (sigla do estado) junto do município, para filtros e listas sem join. */
    protected static function booted(): void
    {
        static::saving(function (Municipality $m) {
            if ($m->state_id && ($m->isDirty('state_id') || ! $m->uf)) {
                $m->uf = State::whereKey($m->state_id)->value('uf');
            }
        });
    }

    public function state(): BelongsTo
    {
        return $this->belongsTo(State::class);
    }

    public function administrativeRegions(): HasMany
    {
        return $this->hasMany(AdministrativeRegion::class);
    }

    public function neighborhoods(): HasMany
    {
        return $this->hasMany(Neighborhood::class);
    }
}
