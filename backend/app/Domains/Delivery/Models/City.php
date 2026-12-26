<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cidade atendida: ligada e configurada só pelo painel. */
class City extends Model
{
    protected $table = 'dl_cities';

    protected $fillable = ['municipality_id', 'intro', 'active', 'courier_network', 'courier_rule', 'fee_limits', 'hidden_categories', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'courier_network' => 'boolean', 'courier_rule' => 'array', 'fee_limits' => 'array', 'hidden_categories' => 'array'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
