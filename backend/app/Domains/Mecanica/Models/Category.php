<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Especialidade (lista da equipe). */
class Category extends Model
{
    protected $table = 'me_categories';

    protected $fillable = ['slug', 'name', 'icon', 'position', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'position' => 'integer'];
    }

    public function workshops(): BelongsToMany
    {
        return $this->belongsToMany(Workshop::class, 'me_workshop_category');
    }
}
