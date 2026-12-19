<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Apontamento de horas por projeto e etapa (aprovação da gestão). */
class TimeEntry extends Model
{
    protected $table = 'mc_time_entries';

    protected $fillable = ['workshop_id', 'employee_id', 'project_id', 'production_order_id', 'stage', 'work_date', 'started_at', 'ended_at', 'minutes', 'note', 'status', 'decided_by', 'decided_at', 'decision_note', 'created_by'];

    protected function casts(): array
    {
        return ['work_date' => 'date', 'decided_at' => 'datetime'];
    }
}
