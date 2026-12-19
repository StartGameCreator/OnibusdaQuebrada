<?php

namespace App\Domains\Rides\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RideDriver extends Model
{
    protected $fillable = [
        'user_id', 'display_name', 'phone', 'municipality_id', 'status', 'review_note', 'reviewed_by', 'approved_at',
        'accepts_cash', 'accepts_pix', 'accepts_card', 'pix_key', 'pix_key_type', 'pix_name',
        'mp_status', 'mp_user_id', 'mp_access_token', 'mp_refresh_token', 'mp_public_key', 'mp_expires_at', 'mp_connected_at',
        'is_online', 'online_since', 'live_lat', 'live_lng', 'live_heading', 'live_accuracy_m', 'live_at', 'online_vehicle_id', 'current_ride_id',
        'rating_avg', 'rating_count', 'rides_done', 'rides_cancelled',
    ];

    protected $hidden = ['phone', 'pix_key', 'mp_access_token', 'mp_refresh_token', 'live_lat', 'live_lng'];

    protected function casts(): array
    {
        return [
            'phone' => 'encrypted', 'pix_key' => 'encrypted', 'mp_access_token' => 'encrypted', 'mp_refresh_token' => 'encrypted',
            'accepts_cash' => 'boolean', 'accepts_pix' => 'boolean', 'accepts_card' => 'boolean', 'is_online' => 'boolean',
            'approved_at' => 'datetime', 'online_since' => 'datetime', 'live_at' => 'datetime', 'mp_expires_at' => 'datetime', 'mp_connected_at' => 'datetime',
            'live_lat' => 'float', 'live_lng' => 'float', 'rating_avg' => 'float',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function vehicles(): HasMany
    {
        return $this->hasMany(RideVehicle::class);
    }

    public function docs(): HasMany
    {
        return $this->hasMany(RideDriverDoc::class);
    }

    public function tariffs(): HasMany
    {
        return $this->hasMany(RideTariff::class);
    }

    public function onlineVehicle(): BelongsTo
    {
        return $this->belongsTo(RideVehicle::class, 'online_vehicle_id');
    }

    public function approved(): bool
    {
        return $this->status === 'approved';
    }

    public function availableNow(): bool
    {
        return $this->approved() && $this->is_online && ! $this->current_ride_id && $this->live_at
            && $this->live_at->gt(now()->subSeconds((int) config('onibus.rides.driver_stale_seconds')));
    }

    public function firstName(): string
    {
        return explode(' ', trim($this->display_name))[0] ?: 'Motorista';
    }

    public function payments(): array
    {
        return array_keys(array_filter(['cash' => $this->accepts_cash, 'pix' => $this->accepts_pix && $this->pix_key, 'card' => $this->accepts_card]));
    }

    /** Como o passageiro vê o motorista (sem telefone nem documentos). */
    public function publicCard(): array
    {
        return [
            'id' => $this->id, 'name' => $this->firstName(), 'avatar' => $this->user?->avatar_url,
            'rating' => round($this->rating_avg, 2), 'ratings' => $this->rating_count, 'rides' => $this->rides_done,
            'since' => $this->approved_at?->format('Y'), 'payments' => $this->payments(),
        ];
    }
}
