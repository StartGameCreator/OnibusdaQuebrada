<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Etapa de um funil. kind: open | won | lost. */
class CrmStage extends Model
{
    protected $table = 'mc_crm_stages';

    protected $fillable = ['pipeline_id', 'name', 'kind', 'position'];

    protected function casts(): array
    {
        return [];
    }
}
