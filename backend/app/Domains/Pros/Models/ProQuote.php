<?php

namespace App\Domains\Pros\Models;

use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProQuote extends Model
{
    protected $fillable = ['pro_request_id', 'pro_profile_id', 'message', 'price_cents', 'price_type', 'available_from', 'duration_days', 'status', 'charged', 'credits_spent', 'viewed_at', 'response_minutes'];

    protected function casts(): array
    {
        return ['available_from' => 'date', 'viewed_at' => 'datetime'];
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ProRequest::class, 'pro_request_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function card(): array
    {
        return [...$this->only(['id', 'pro_request_id', 'message', 'price_cents', 'price_type', 'duration_days', 'status', 'response_minutes']),
            'price_label' => ProCatalog::QUOTE_PRICE_TYPES[$this->price_type] ?? $this->price_type,
            'available_from' => $this->available_from?->toDateString(), 'created_at' => $this->created_at?->toIso8601String(), 'viewed' => (bool) $this->viewed_at];
    }
}
