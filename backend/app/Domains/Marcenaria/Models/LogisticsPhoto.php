<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto de entrega, ocorrência ou chamado (disco privado). */
class LogisticsPhoto extends Model
{
    protected $table = 'mc_logistics_photos';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'delivery_id', 'occurrence_id', 'ticket_id', 'kind', 'path', 'bytes', 'user_id', 'by_customer', 'created_at'];

    protected function casts(): array
    {
        return ['by_customer' => 'boolean', 'created_at' => 'datetime'];
    }
}
