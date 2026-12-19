<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProSubscription extends Model
{
    protected $fillable = ['pro_profile_id', 'pro_plan_id', 'starts_at', 'ends_at', 'price_cents', 'source', 'status', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(ProPlan::class, 'pro_plan_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }
}
