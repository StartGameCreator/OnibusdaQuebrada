<?php

namespace App\Domains\Marketplace\Models;

use Illuminate\Database\Eloquent\Model;

class MarketplaceIntegration extends Model
{
    protected $fillable = ['name', 'site_url', 'api_base_url', 'api_key', 'api_enabled', 'featured', 'last_synced_at'];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return ['api_key' => 'encrypted', 'api_enabled' => 'boolean', 'featured' => 'array', 'last_synced_at' => 'datetime'];
    }
}
