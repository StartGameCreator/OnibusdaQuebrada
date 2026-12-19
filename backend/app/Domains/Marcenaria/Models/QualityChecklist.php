<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de checklist de qualidade da marcenaria (seção 23). */
class QualityChecklist extends Model
{
    protected $table = 'mc_quality_checklists';

    protected $fillable = ['workshop_id', 'kind', 'name', 'items', 'active'];

    protected function casts(): array
    {
        return ['items' => 'array', 'active' => 'boolean'];
    }
}
