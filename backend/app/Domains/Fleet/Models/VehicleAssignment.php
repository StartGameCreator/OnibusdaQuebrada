<?php

namespace App\Domains\Fleet\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleAssignment extends Model
{
    public const SHIFTS = ['dawn', 'morning', 'afternoon', 'night'];

    protected $fillable = ['vehicle_id', 'user_id', 'shift', 'valid_from', 'valid_until'];

    protected function casts(): array
    {
        return ['valid_from' => 'date', 'valid_until' => 'date'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
