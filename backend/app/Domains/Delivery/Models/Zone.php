<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Zone extends Model
{
    protected $table = 'dl_zones';

    protected $fillable = ['store_id', 'municipality_id', 'neighborhood', 'neighborhood_key', 'fee_cents', 'blocked'];

    protected function casts(): array
    {
        return ['blocked' => 'boolean', 'fee_cents' => 'integer'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
