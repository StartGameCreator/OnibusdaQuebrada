<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    protected $table = 'dl_categories';

    protected $fillable = ['slug', 'name', 'icon', 'regulated', 'position', 'active'];

    protected function casts(): array
    {
        return ['regulated' => 'boolean', 'active' => 'boolean'];
    }
}
