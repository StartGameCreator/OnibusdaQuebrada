<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Máquina ou estação de trabalho (seção 22). Nenhum comando é enviado ao equipamento. */
class WorkCenter extends Model
{
    protected $table = 'mc_work_centers';

    protected $fillable = ['workshop_id', 'branch_id', 'kind', 'type', 'name', 'manufacturer', 'model', 'serial', 'capacity_note', 'restrictions', 'hourly_cost_cents', 'power_kw', 'daily_minutes', 'status', 'preventive_every_hours', 'integration_note'];

    protected function casts(): array
    {
        return ['power_kw' => 'float'];
    }
}
