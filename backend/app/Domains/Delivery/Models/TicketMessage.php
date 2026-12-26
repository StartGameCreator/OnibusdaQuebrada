<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class TicketMessage extends Model
{
    protected $table = 'dl_ticket_messages';

    public $timestamps = false;

    protected $fillable = ['ticket_id', 'author', 'user_id', 'body', 'created_at'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'created_at' => 'datetime'];
    }
}
