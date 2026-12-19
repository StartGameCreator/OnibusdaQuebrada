<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

class ProPlan extends Model
{
    protected $fillable = ['slug', 'name', 'price_cents', 'period_days', 'monthly_quotes', 'credits_included', 'max_services', 'max_portfolio', 'search_boost', 'badge', 'description', 'is_default', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['search_boost' => 'boolean', 'is_default' => 'boolean', 'is_active' => 'boolean'];
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->where('is_active', true)->first();
    }

    public function card(): array
    {
        return $this->only(['id', 'slug', 'name', 'price_cents', 'period_days', 'monthly_quotes', 'credits_included', 'max_services', 'max_portfolio', 'search_boost', 'badge', 'description', 'is_default']);
    }
}
