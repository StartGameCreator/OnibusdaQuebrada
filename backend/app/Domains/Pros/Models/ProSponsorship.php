<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProSponsorship extends Model
{
    protected $fillable = ['pro_profile_id', 'pro_category_id', 'municipality_id', 'starts_at', 'ends_at', 'price_cents', 'impressions', 'clicks', 'status', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function scopeRunning($q)
    {
        return $q->where('status', 'active')->where('starts_at', '<=', now())->where('ends_at', '>', now());
    }
}
