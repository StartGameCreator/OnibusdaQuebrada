<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Coupon extends Model
{
    protected $table = 'dl_coupons';

    protected $fillable = ['store_id', 'category_id', 'user_id', 'code', 'title', 'kind', 'value', 'min_cents', 'max_discount_cents', 'first_order', 'total_limit', 'per_user', 'used', 'stackable', 'platform_share_bp', 'listed', 'starts_at', 'ends_at', 'active', 'created_by'];

    protected function casts(): array
    {
        return ['first_order' => 'boolean', 'stackable' => 'boolean', 'listed' => 'boolean', 'active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'value' => 'integer', 'min_cents' => 'integer', 'max_discount_cents' => 'integer', 'total_limit' => 'integer', 'per_user' => 'integer', 'used' => 'integer', 'platform_share_bp' => 'integer'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function uses(): HasMany
    {
        return $this->hasMany(CouponUse::class);
    }
}
