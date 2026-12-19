<?php

namespace App\Domains\Carangos\Models;

use Illuminate\Database\Eloquent\Model;

class CarBrand extends Model
{
    public $timestamps = false;

    protected $fillable = ['slug', 'name', 'types', 'popular', 'is_active'];

    protected function casts(): array
    {
        return ['types' => 'array', 'popular' => 'boolean', 'is_active' => 'boolean'];
    }
}
