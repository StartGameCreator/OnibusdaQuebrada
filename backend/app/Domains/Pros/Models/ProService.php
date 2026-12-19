<?php

namespace App\Domains\Pros\Models;

use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProService extends Model
{
    protected $fillable = ['pro_profile_id', 'pro_category_id', 'title', 'description', 'price_cents', 'price_type', 'unit', 'duration_minutes', 'bookable', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['bookable' => 'boolean', 'is_active' => 'boolean'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ProCategory::class, 'pro_category_id');
    }

    public function card(): array
    {
        return [...$this->only(['id', 'title', 'description', 'price_cents', 'price_type', 'unit', 'duration_minutes', 'bookable', 'is_active', 'sort', 'pro_category_id']),
            'unit_label' => ProCatalog::UNITS[$this->unit] ?? $this->unit, 'category' => $this->category?->name];
    }
}
