<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cidade em destaque no site. */
class City extends Model
{
    protected $table = 'me_cities';

    protected $fillable = ['municipality_id', 'intro', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'position' => 'integer'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
