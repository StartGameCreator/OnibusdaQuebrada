<?php

namespace App\Domains\Rides\Models;

use App\Domains\Rides\Support\RideCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RideVehicle extends Model
{
    protected $fillable = ['ride_driver_id', 'kind', 'plate', 'make', 'model', 'color', 'year', 'seats', 'cargo_note', 'categories', 'status', 'review_note', 'active'];

    protected function casts(): array
    {
        return ['categories' => 'array', 'active' => 'boolean'];
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(RideDriver::class, 'ride_driver_id');
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'kind_label' => RideCatalog::VEHICLE_KINDS[$this->kind] ?? $this->kind,
            'plate' => $this->plate, 'make' => $this->make, 'model' => $this->model, 'color' => $this->color, 'year' => $this->year, 'seats' => $this->seats,
            'cargo_note' => $this->cargo_note, 'categories' => $this->categories ?? [], 'status' => $this->status, 'active' => $this->active, 'review_note' => $this->review_note,
        ];
    }
}
