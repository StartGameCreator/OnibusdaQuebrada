<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Etapa configurável do PCP (seção 20). */
class OperationType extends Model
{
    protected $table = 'mc_operation_types';

    protected $fillable = ['workshop_id', 'key', 'name', 'stage', 'piece_step', 'position', 'default_minutes', 'default_work_center_id', 'checklist', 'quality_kind', 'default_on', 'active'];

    protected function casts(): array
    {
        return ['checklist' => 'array', 'default_on' => 'boolean', 'active' => 'boolean'];
    }
}
