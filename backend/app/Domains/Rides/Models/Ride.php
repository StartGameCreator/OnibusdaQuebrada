<?php

namespace App\Domains\Rides\Models;

use App\Domains\Identity\Models\User;
use App\Domains\Rides\Support\RideCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Ride extends Model
{
    public const ACTIVE = ['requested', 'accepted', 'arrived', 'in_progress'];

    protected $fillable = ['code', 'share_token', 'passenger_id', 'ride_driver_id', 'ride_vehicle_id', 'category', 'status', 'origin_lat', 'origin_lng', 'origin_address',
        'dest_lat', 'dest_lng', 'dest_address', 'distance_m', 'duration_s', 'polyline', 'route_source', 'price_cents', 'discount_cents', 'final_cents', 'ride_promo_id',
        'payment_method', 'notes', 'delivery', 'helpers', 'start_pin', 'expires_at', 'accepted_at', 'arrived_at', 'started_at', 'completed_at', 'cancelled_at',
        'cancelled_by', 'cancel_reason'];

    protected $hidden = ['start_pin', 'share_token'];

    protected function casts(): array
    {
        return [
            'delivery' => 'encrypted:array', 'expires_at' => 'datetime', 'accepted_at' => 'datetime', 'arrived_at' => 'datetime', 'started_at' => 'datetime',
            'completed_at' => 'datetime', 'cancelled_at' => 'datetime', 'origin_lat' => 'float', 'origin_lng' => 'float', 'dest_lat' => 'float', 'dest_lng' => 'float',
        ];
    }

    public function passenger(): BelongsTo
    {
        return $this->belongsTo(User::class, 'passenger_id');
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(RideDriver::class, 'ride_driver_id');
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(RideVehicle::class, 'ride_vehicle_id');
    }

    public function promo(): BelongsTo
    {
        return $this->belongsTo(RidePromo::class, 'ride_promo_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(RideMessage::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(RideRating::class);
    }

    public function active(): bool
    {
        return in_array($this->status, self::ACTIVE, true);
    }

    /**
     * Visão da corrida para quem participa. $as: passenger | driver | share (acompanhamento público).
     * O PIN só vai para o passageiro; o Pix do motorista só aparece depois de a corrida começar.
     */
    public function view(string $as): array
    {
        $d = $this->driver;
        $live = $d && in_array($this->status, ['accepted', 'arrived', 'in_progress'], true) && $d->live_lat !== null
            ? ['lat' => round($d->live_lat, 5), 'lng' => round($d->live_lng, 5), 'heading' => $d->live_heading, 'at' => $d->live_at?->toIso8601String()] : null;
        $base = [
            'id' => $this->id, 'code' => $this->code, 'status' => $this->status, 'category' => $this->category,
            'category_label' => RideCatalog::CATEGORIES[$this->category][0] ?? $this->category,
            'origin' => ['lat' => $this->origin_lat, 'lng' => $this->origin_lng, 'address' => $this->origin_address],
            'dest' => ['lat' => $this->dest_lat, 'lng' => $this->dest_lng, 'address' => $this->dest_address],
            'distance_m' => $this->distance_m, 'duration_s' => $this->duration_s, 'polyline' => $this->polyline,
            'driver' => $d?->publicCard(), 'vehicle' => $this->vehicle?->only(['kind', 'plate', 'make', 'model', 'color', 'year']), 'driver_live' => $live,
            'times' => collect(['created' => $this->created_at, 'accepted' => $this->accepted_at, 'arrived' => $this->arrived_at, 'started' => $this->started_at, 'completed' => $this->completed_at, 'cancelled' => $this->cancelled_at])
                ->map(fn ($t) => $t?->toIso8601String()),
        ];
        if ($as === 'share') {
            return $base;
        }
        $pay = in_array($this->status, ['in_progress', 'completed'], true) && $this->payment_method === 'pix' && $d?->pix_key
            ? ['pix_key' => $d->pix_key, 'pix_key_type' => $d->pix_key_type, 'pix_name' => $d->pix_name] : null;

        return $base + [
            'price_cents' => $this->price_cents, 'discount_cents' => $this->discount_cents, 'final_cents' => $this->final_cents ?? max(0, $this->price_cents - $this->discount_cents),
            'payment_method' => $this->payment_method, 'payment_label' => RideCatalog::PAYMENTS[$this->payment_method] ?? $this->payment_method, 'pix' => $pay,
            'notes' => $this->notes, 'delivery' => $this->delivery, 'helpers' => $this->helpers, 'promo' => $this->promo?->only(['id', 'title', 'merchant_name']),
            'expires_at' => $this->expires_at?->toIso8601String(), 'cancelled_by' => $this->cancelled_by, 'cancel_reason' => $this->cancel_reason,
            'route_source' => $this->route_source,
            'rated' => $this->relationLoaded('ratings') ? $this->ratings->pluck('by') : $this->ratings()->pluck('by'),
        ] + ($as === 'passenger' ? ['pin' => $this->start_pin, 'share_token' => $this->share_token] : [
            'passenger' => ['name' => explode(' ', trim((string) $this->passenger?->name))[0] ?: 'Passageiro', 'avatar' => $this->passenger?->avatar_url],
        ]);
    }
}
