<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Chamado de assistência técnica (ordem de serviço). */
class ServiceTicket extends Model
{
    protected $table = 'mc_service_tickets';

    protected $fillable = ['workshop_id', 'code', 'order_id', 'project_id', 'warranty_id', 'customer_user_id', 'customer_id', 'channel', 'category', 'priority', 'description', 'status', 'under_warranty', 'warranty_note', 'assigned_user_id', 'parts', 'parts_cost_cents', 'labor_minutes', 'labor_cost_cents', 'travel_cost_cents', 'extra_cost_cents', 'total_cost_cents', 'cost_complete', 'charged_to', 'receivable_id', 'production_order_id', 'resolution', 'customer_rating', 'customer_comment', 'resolved_at', 'closed_at', 'created_by'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'AT-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['under_warranty' => 'boolean', 'parts' => 'array', 'cost_complete' => 'boolean', 'resolved_at' => 'datetime', 'closed_at' => 'datetime'];
    }
}
