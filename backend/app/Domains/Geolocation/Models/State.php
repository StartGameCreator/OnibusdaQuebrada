<?php

namespace App\Domains\Geolocation\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class State extends Model
{
    protected $fillable = ['name', 'uf', 'ibge_code', 'region_code', 'region_name'];

    public function municipalities(): HasMany
    {
        return $this->hasMany(Municipality::class);
    }
}
