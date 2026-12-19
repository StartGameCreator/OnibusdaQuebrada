<?php

namespace App\Domains\Tracking\Models;

use App\Domains\Company\Models\Company;
use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Identity\Models\User;
use App\Domains\Transit\Models\LineVariant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OperationalSession extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_ENDED = 'ended';

    public const STATUS_EXPIRED = 'expired';

    protected $fillable = [
        'public_id', 'user_id', 'company_id', 'vehicle_id', 'line_variant_id', 'shift', 'source', 'status',
        'started_at', 'ended_at', 'end_reason', 'last_position_at', 'last_history_at',
        'accepted_samples', 'rejected_samples', 'device_label', 'is_demo',
        'active_vehicle_key', 'active_user_key',
    ];

    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at' => 'datetime',
            'last_position_at' => 'datetime',
            'last_history_at' => 'datetime',
            'is_demo' => 'boolean',
        ];
    }

    public function getRouteKeyName(): string
    {
        return 'public_id';
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(LineVariant::class, 'line_variant_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(VehiclePositionHistory::class);
    }
}
