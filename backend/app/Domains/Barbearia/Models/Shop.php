<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Shop extends Model
{
    protected $table = 'bb_shops';

    protected $fillable = ['owner_user_id', 'slug', 'name', 'about', 'status', 'municipality_id', 'neighborhood', 'address', 'lat', 'lng', 'whatsapp', 'instagram', 'google_maps_url', 'hours', 'booking', 'queue_enabled', 'queue_open', 'logo_path', 'cover_path', 'rating_avg', 'rating_count', 'suspended_reason', 'published_at'];

    protected function casts(): array
    {
        return ['hours' => 'array', 'booking' => 'array', 'queue_enabled' => 'boolean', 'queue_open' => 'boolean', 'lat' => 'float', 'lng' => 'float', 'rating_avg' => 'float', 'published_at' => 'datetime'];
    }

    public const BOOKING_DEFAULTS = ['step_min' => 15, 'min_advance_min' => 60, 'max_days' => 30, 'deposit_mode' => 'none', 'deposit_bp' => 0,
        'cancel_window_hours' => 2, 'pay_timeout_min' => 30];

    public function bookingRules(): array
    {
        return array_merge(self::BOOKING_DEFAULTS, array_intersect_key((array) $this->booking, self::BOOKING_DEFAULTS));
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }

    public function services(): HasMany
    {
        return $this->hasMany(Service::class)->orderBy('position')->orderBy('id');
    }

    public function photos(): HasMany
    {
        return $this->hasMany(ShopPhoto::class)->orderBy('position');
    }

    public function paymentAccount(): HasOne
    {
        return $this->hasOne(PaymentAccount::class);
    }
}
