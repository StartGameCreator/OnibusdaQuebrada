<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Delivery extends Model
{
    protected $table = 'dl_deliveries';

    protected $fillable = ['order_id', 'store_id', 'courier_id', 'mode', 'status', 'pay_cents', 'operator', 'tracking_url', 'search_started_at', 'assigned_at', 'picked_at', 'done_at', 'paid_at', 'pay_confirmed_at'];

    protected function casts(): array
    {
        return ['pay_cents' => 'integer', 'search_started_at' => 'datetime', 'assigned_at' => 'datetime', 'picked_at' => 'datetime', 'done_at' => 'datetime', 'paid_at' => 'datetime', 'pay_confirmed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(DeliveryOffer::class)->orderBy('id');
    }
}
