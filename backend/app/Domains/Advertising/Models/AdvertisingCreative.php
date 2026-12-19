<?php

namespace App\Domains\Advertising\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class AdvertisingCreative extends Model
{
    public const FORMATS = ['banner', 'card', 'offer', 'coupon', 'radio_spot'];

    protected $fillable = ['advertising_campaign_id', 'format', 'title', 'body', 'image_path', 'link_url', 'coupon_code', 'review_status'];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(AdvertisingCampaign::class, 'advertising_campaign_id');
    }

    /** Imagens de anúncio são públicas (disco `public`). */
    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }
}
