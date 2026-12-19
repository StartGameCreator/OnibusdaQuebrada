<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Operação de uma ordem de produção: responsável, máquina, datas, tempos, checklist, dependências. */
class ProductionOperation extends Model
{
    protected $table = 'mc_production_operations';

    protected $fillable = ['workshop_id', 'production_order_id', 'operation_type_id', 'name', 'stage', 'piece_step', 'position', 'status', 'assigned_user_id', 'work_center_id', 'planned_start', 'planned_end', 'started_at', 'finished_at', 'estimated_minutes', 'actual_minutes', 'checklist', 'depends_on', 'materials', 'notes', 'quality_kind', 'is_rework', 'nonconformity_id'];

    protected function casts(): array
    {
        return ['planned_start' => 'datetime', 'planned_end' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'checklist' => 'array', 'depends_on' => 'array', 'materials' => 'array', 'is_rework' => 'boolean'];
    }

    public function type()
    {
        return $this->belongsTo(OperationType::class, 'operation_type_id');
    }
}
