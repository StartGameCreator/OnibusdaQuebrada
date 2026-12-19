<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProCategory extends Model
{
    protected $fillable = ['parent_id', 'slug', 'name', 'icon', 'council', 'quote_credits', 'questions', 'sort', 'is_active'];

    protected function casts(): array
    {
        return ['questions' => 'array', 'is_active' => 'boolean'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort')->orderBy('name');
    }

    public function card(): array
    {
        return ['id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'icon' => $this->icon, 'council' => $this->council, 'parent_id' => $this->parent_id];
    }
}
