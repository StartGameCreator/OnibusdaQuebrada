<?php

namespace App\Domains\Advertising\Models;

use Illuminate\Database\Eloquent\Model;

class AdvertisingPlacement extends Model
{
    protected $fillable = ['key', 'name', 'is_enabled', 'programmatic_enabled', 'adsense_slot_id', 'frequency_cap_per_hour'];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'programmatic_enabled' => 'boolean'];
    }
}
