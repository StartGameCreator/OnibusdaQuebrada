<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Ordem de produção (Kanban da fase 5). Criada quando o pedido entra em produção. */
class ProductionOrder extends Model
{
    protected $table = 'mc_production_orders';

    protected $fillable = ['workshop_id', 'order_id', 'project_id', 'code', 'stage', 'assigned_user_id', 'due_on', 'started_at', 'finished_at', 'notes', 'position', 'priority', 'planned_start', 'planned_end', 'released_at', 'released_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'planned_start' => 'date', 'planned_end' => 'date', 'released_at' => 'datetime'];
    }
}
