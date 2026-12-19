<?php

namespace App\Domains\Advertising\Models;

use Illuminate\Database\Eloquent\Model;

/** Planos comerciais. Preços e condições vêm do painel (nunca do código). */
class AdvertisingPlan extends Model
{
    public const TIERS = ['bronze', 'silver', 'gold', 'premium', 'regional_sponsor', 'radio_sponsor'];

    protected $fillable = ['name', 'tier', 'price_cents', 'duration_days', 'max_regions', 'priority', 'placements', 'description', 'is_active'];

    protected function casts(): array
    {
        return ['placements' => 'array', 'is_active' => 'boolean'];
    }
}
