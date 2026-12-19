<?php

namespace App\Domains\Tracking\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehiclePositionHistory extends Model
{
    protected $table = 'vehicle_position_history';

    public $timestamps = false;

    protected $fillable = [
        'operational_session_id', 'vehicle_id', 'line_variant_id', 'lat', 'lng', 'speed_kmh', 'heading',
        'accuracy_m', 'is_offline_replay', 'recorded_at', 'received_at',
    ];

    protected function casts(): array
    {
        return [
            'lat' => 'float', 'lng' => 'float', 'speed_kmh' => 'float', 'heading' => 'float', 'accuracy_m' => 'float',
            'is_offline_replay' => 'boolean', 'recorded_at' => 'datetime', 'received_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(OperationalSession::class, 'operational_session_id');
    }
}
