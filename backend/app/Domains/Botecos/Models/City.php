<?php

namespace App\Domains\Botecos\Models;

use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cidade atendida pelo Botecos, com página própria (ADR-101). O município vem da lista do IBGE. */
class City extends Model
{
    protected $table = 'bt_cities';

    protected $fillable = ['municipality_id', 'slug', 'name', 'intro', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }
}
