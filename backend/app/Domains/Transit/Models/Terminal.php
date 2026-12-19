<?php

namespace App\Domains\Transit\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Terminal extends Model
{
    protected $fillable = [
        'municipality_id', 'administrative_region_id', 'name', 'lat', 'lng', 'address', 'is_accessible',
        'source', 'source_reference', 'source_updated_at', 'validation_status', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'is_accessible' => 'boolean', 'is_demo' => 'boolean', 'source_updated_at' => 'datetime'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
