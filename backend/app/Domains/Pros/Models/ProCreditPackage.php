<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

class ProCreditPackage extends Model
{
    protected $fillable = ['name', 'credits', 'price_cents', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
