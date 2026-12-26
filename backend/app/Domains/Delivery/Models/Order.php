<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Pedido: um por loja, com a fotografia dos preços e das condições da compra. Status só muda pelo OrderService. */
class Order extends Model
{
    protected $table = 'dl_orders';

    protected $fillable = ['code', 'request_key', 'store_id', 'user_id', 'status', 'kind', 'delivery_mode', 'pay_method', 'pay_status', 'customer_name', 'customer_phone', 'address', 'neighborhood', 'municipality_id', 'distance_m', 'subtotal_cents', 'delivery_cents', 'discount_store_cents',
        'discount_platform_cents', 'total_cents', 'change_for_cents', 'discounts', 'terms', 'commission_cents', 'coupon_id', 'points_used', 'note', 'confirm_code', 'code_attempts', 'prep_minutes', 'expected_at', 'closed_by', 'close_reason', 'expires_at', 'received_at', 'accepted_at',
        'ready_at', 'delivered_at', 'cancelled_at', 'stock_taken'];

    protected $hidden = ['customer_name', 'customer_phone', 'address', 'confirm_code'];

    protected function casts(): array
    {
        return ['customer_name' => 'encrypted', 'customer_phone' => 'encrypted', 'address' => 'encrypted:array', 'confirm_code' => 'encrypted', 'discounts' => 'array', 'terms' => 'array', 'subtotal_cents' => 'integer', 'delivery_cents' => 'integer', 'discount_store_cents' => 'integer',
            'discount_platform_cents' => 'integer', 'total_cents' => 'integer', 'change_for_cents' => 'integer', 'commission_cents' => 'integer', 'points_used' => 'integer', 'distance_m' => 'integer', 'code_attempts' => 'integer', 'prep_minutes' => 'integer', 'stock_taken' => 'boolean',
            'expected_at' => 'datetime', 'expires_at' => 'datetime', 'received_at' => 'datetime', 'accepted_at' => 'datetime', 'ready_at' => 'datetime', 'delivered_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class)->withTrashed();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class)->orderBy('id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    public function delivery(): HasOne
    {
        return $this->hasOne(Delivery::class);
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }
}
