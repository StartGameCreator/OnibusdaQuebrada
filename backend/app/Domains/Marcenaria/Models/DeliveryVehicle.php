<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Veículo de entrega. */
class DeliveryVehicle extends Model
{
    protected $table = 'mc_vehicles';

    protected $fillable = ['workshop_id', 'name', 'plate', 'capacity_kg', 'capacity_m3', 'status', 'notes'];

    protected function casts(): array
    {
        return ['capacity_m3' => 'float'];
    }
}
