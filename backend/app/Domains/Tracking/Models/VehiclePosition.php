<?php

namespace App\Domains\Tracking\Models;

use Illuminate\Database\Eloquent\Model;

/** Última posição persistida por veículo (fallback do Redis e consultas administrativas). */
class VehiclePosition extends Model
{
    protected $primaryKey = 'vehicle_id';

    public $incrementing = false;

    const CREATED_AT = null;

    protected $fillable = [
        'vehicle_id', 'operational_session_id', 'lat', 'lng', 'speed_kmh', 'heading', 'accuracy_m', 'recorded_at',
    ];

    protected function casts(): array
    {
        return ['lat' => 'float', 'lng' => 'float', 'recorded_at' => 'datetime'];
    }
}
