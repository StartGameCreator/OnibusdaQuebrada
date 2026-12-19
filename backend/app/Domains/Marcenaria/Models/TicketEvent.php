<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Histórico do chamado (imutável). */
class TicketEvent extends Model
{
    protected $table = 'mc_ticket_events';

    public $timestamps = false;

    protected $fillable = ['ticket_id', 'kind', 'body', 'user_id', 'by_customer', 'created_at'];

    protected function casts(): array
    {
        return ['by_customer' => 'boolean', 'created_at' => 'datetime'];
    }
}
