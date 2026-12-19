<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class FurnitureTemplate extends Model
{
    protected $table = 'mc_furniture_templates';

    protected $fillable = ['workshop_id', 'slug', 'name', 'category', 'description', 'engine_key', 'parameters', 'defaults', 'rules_version', 'is_public', 'active'];

    protected function casts(): array
    {
        return ['parameters' => 'array', 'defaults' => 'array', 'is_public' => 'boolean', 'active' => 'boolean'];
    }
}
