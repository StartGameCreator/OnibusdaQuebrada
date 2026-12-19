<?php

namespace App\Domains\Geolocation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Neighborhood extends Model
{
    protected $fillable = ['municipality_id', 'administrative_region_id', 'name'];

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function administrativeRegion(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class);
    }
}
