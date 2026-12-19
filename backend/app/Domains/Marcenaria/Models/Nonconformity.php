<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Não conformidade com custo do erro e retrabalho (seção 23). */
class Nonconformity extends Model
{
    protected $table = 'mc_nonconformities';

    protected $fillable = ['workshop_id', 'code', 'production_order_id', 'operation_id', 'inspection_id', 'piece_id', 'cause', 'severity', 'description', 'status', 'scrap_piece', 'material_cost_cents', 'labor_minutes', 'labor_cost_cents', 'extra_cost_cents', 'total_cost_cents', 'cost_complete', 'rework_operation_id', 'resolution', 'user_id', 'closed_by', 'closed_at'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'NC-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['scrap_piece' => 'boolean', 'cost_complete' => 'boolean', 'closed_at' => 'datetime'];
    }
}
