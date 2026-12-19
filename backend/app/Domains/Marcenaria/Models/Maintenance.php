<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Manutenção preventiva ou corretiva de uma máquina. */
class Maintenance extends Model
{
    protected $table = 'mc_maintenances';

    protected $fillable = ['workshop_id', 'work_center_id', 'kind', 'status', 'due_on', 'done_at', 'description', 'cost_cents', 'downtime_minutes', 'user_id'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done_at' => 'datetime'];
    }
}
