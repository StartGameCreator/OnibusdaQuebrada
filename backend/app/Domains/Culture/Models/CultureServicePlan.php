<?php

namespace App\Domains\Culture\Models;

use Illuminate\Database\Eloquent\Model;

class CultureServicePlan extends Model
{
    protected $fillable = ['name', 'description', 'price_cents', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function toApiArray(): array
    {
        return $this->only(['id', 'name', 'description', 'price_cents', 'is_active', 'sort']);
    }
}
