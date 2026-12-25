<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Category extends Model
{
    protected $table = 'bt_categories';

    protected $fillable = ['slug', 'name', 'icon', 'position', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function places(): HasMany
    {
        return $this->hasMany(Place::class);
    }
}
