<?php

namespace App\Domains\Gambiras\Models;

use Illuminate\Database\Eloquent\Model;

class GambiraCategory extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'name', 'icon', 'services', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['services' => 'boolean', 'is_active' => 'boolean'];
    }
}
