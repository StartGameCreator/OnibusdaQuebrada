<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Entrega, montagem ou visita de assistência (agenda, rota, comprovante, termo e aceite). */
class Delivery extends Model
{
    protected $table = 'mc_deliveries';

    protected $fillable = ['workshop_id', 'code', 'order_id', 'ticket_id', 'kind', 'status', 'scheduled_start', 'scheduled_end', 'route_date', 'route_position', 'vehicle_id', 'crew_id', 'driver_user_id', 'address', 'lat', 'lng', 'contact_name', 'contact_phone', 'loading_checklist', 'tools_checklist', 'instructions', 'departed_at', 'arrived_at', 'completed_at', 'received_by_name', 'received_by_document', 'completion_term', 'completion_hash', 'customer_rating', 'customer_comment', 'failure_reason', 'labor_minutes', 'created_by'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'EN-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['scheduled_start' => 'datetime', 'scheduled_end' => 'datetime', 'route_date' => 'date', 'address' => 'encrypted', 'contact_phone' => 'encrypted', 'loading_checklist' => 'array', 'tools_checklist' => 'array', 'departed_at' => 'datetime', 'arrived_at' => 'datetime', 'completed_at' => 'datetime', 'lat' => 'float', 'lng' => 'float'];
    }
}
