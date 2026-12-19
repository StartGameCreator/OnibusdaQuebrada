<?php

namespace App\Domains\Rides\Models;

use Illuminate\Database\Eloquent\Model;

class RidePromo extends Model
{
    protected $fillable = ['kind', 'title', 'description', 'merchant_name', 'merchant_url', 'merchant_address', 'merchant_lat', 'merchant_lng', 'radius_m', 'coupon_code', 'benefit',
        'discount_percent', 'discount_cents', 'max_discount_cents', 'categories', 'municipality_id', 'uf', 'starts_at', 'ends_at', 'max_uses', 'uses', 'per_user_limit', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['categories' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'active' => 'boolean', 'merchant_lat' => 'float', 'merchant_lng' => 'float'];
    }

    public function scopeLive($q)
    {
        return $q->where('active', true)->where(fn ($w) => $w->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->where(fn ($w) => $w->whereNull('max_uses')->orWhereColumn('uses', '<', 'max_uses'));
    }

    /** Desconto em centavos sobre um preço (para promoções de desconto bancadas pelo motorista). */
    public function discountFor(int $price): int
    {
        if ($this->kind !== 'ride_discount') {
            return 0;
        }
        $d = $this->discount_percent ? (int) round($price * $this->discount_percent / 100) : (int) $this->discount_cents;
        if ($this->max_discount_cents) {
            $d = min($d, (int) $this->max_discount_cents);
        }

        return max(0, min($d, $price));
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'title' => $this->title, 'description' => $this->description, 'merchant_name' => $this->merchant_name,
            'merchant_url' => $this->merchant_url, 'merchant_address' => $this->merchant_address, 'benefit' => $this->benefit,
            'has_place' => $this->merchant_lat !== null, 'merchant_lat' => $this->merchant_lat, 'merchant_lng' => $this->merchant_lng, 'radius_m' => $this->radius_m,
            'discount_percent' => $this->discount_percent, 'discount_cents' => $this->discount_cents, 'max_discount_cents' => $this->max_discount_cents,
            'categories' => $this->categories, 'ends_at' => $this->ends_at?->toIso8601String(),
        ];
    }
}
