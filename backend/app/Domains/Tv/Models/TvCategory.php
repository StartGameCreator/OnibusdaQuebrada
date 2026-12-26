<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Canal do menu (sem parent_id) ou categoria dentro de um canal. */
class TvCategory extends Model
{
    protected $table = 'tv_categories';

    protected $fillable = ['parent_id', 'slug', 'name', 'description', 'icon', 'image_path', 'position', 'in_menu', 'active'];

    protected function casts(): array
    {
        return ['in_menu' => 'boolean', 'active' => 'boolean', 'position' => 'integer'];
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function programs(): HasMany
    {
        return $this->hasMany(TvProgram::class, 'category_id');
    }
}
