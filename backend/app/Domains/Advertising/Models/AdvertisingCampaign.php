<?php

namespace App\Domains\Advertising\Models;

use App\Domains\Billing\Models\Invoice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdvertisingCampaign extends Model
{
    protected $fillable = [
        'advertiser_id', 'advertising_plan_id', 'name', 'status', 'starts_on', 'ends_on',
        'municipality_ids', 'line_ids', 'placements', 'renewed_from_id', 'review_note', 'reviewed_by',
    ];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'ends_on' => 'date', 'municipality_ids' => 'array', 'line_ids' => 'array', 'placements' => 'array'];
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(Advertiser::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(AdvertisingPlan::class, 'advertising_plan_id');
    }

    public function creatives(): HasMany
    {
        return $this->hasMany(AdvertisingCreative::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }
}
