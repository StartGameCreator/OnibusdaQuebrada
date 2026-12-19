<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Funil comercial (CRM, seção 13). Uma marcenaria pode ter vários. */
class CrmPipeline extends Model
{
    protected $table = 'mc_crm_pipelines';

    protected $fillable = ['workshop_id', 'name', 'is_default', 'position'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }
}
