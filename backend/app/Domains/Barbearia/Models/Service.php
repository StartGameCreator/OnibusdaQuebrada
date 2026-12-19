<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class Service extends Model
{
    protected $table = 'bb_services';

    protected $fillable = ['shop_id', 'name', 'description', 'category', 'duration_min', 'price_cents', 'price_from', 'commission_bp', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'price_from' => 'boolean'];
    }
}
