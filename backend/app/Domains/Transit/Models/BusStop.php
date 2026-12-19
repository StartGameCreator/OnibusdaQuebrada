<?php

namespace App\Domains\Transit\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pontos de ônibus. Cadastro e itinerários por parada entram na Fase 2. */
class BusStop extends Model
{
    protected $fillable = [
        'municipality_id', 'code', 'name', 'lat', 'lng', 'has_shelter', 'is_accessible',
        'source', 'source_reference', 'source_updated_at', 'validation_status', 'is_demo',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float', 'lng' => 'float', 'has_shelter' => 'boolean', 'is_accessible' => 'boolean',
            'is_demo' => 'boolean', 'source_updated_at' => 'datetime',
        ];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
