<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Ocorrência na entrega/montagem (pode pedir peças). */
class DeliveryOccurrence extends Model
{
    protected $table = 'mc_delivery_occurrences';

    protected $fillable = ['workshop_id', 'delivery_id', 'kind', 'description', 'parts_needed', 'status', 'resolution', 'ticket_id', 'user_id'];

    protected function casts(): array
    {
        return ['parts_needed' => 'array'];
    }
}
