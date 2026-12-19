<?php

namespace App\Domains\Billing\Models;

use App\Domains\Advertising\Models\Advertiser;
use App\Domains\Advertising\Models\AdvertisingCampaign;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = ['advertiser_id', 'subscription_id', 'advertising_campaign_id', 'description', 'amount_cents', 'due_on', 'status', 'paid_at'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_at' => 'datetime'];
    }

    public function advertiser(): BelongsTo
    {
        return $this->belongsTo(Advertiser::class);
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdvertisingCampaign::class, 'advertising_campaign_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
