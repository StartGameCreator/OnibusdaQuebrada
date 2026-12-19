<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class WhatsAppOutbox extends Model
{
    protected $table = 'mc_whatsapp_outbox';

    protected $fillable = ['user_id', 'event', 'template', 'params', 'status', 'attempts', 'provider', 'provider_message_id', 'error', 'sent_at'];

    protected function casts(): array
    {
        return ['params' => 'array', 'sent_at' => 'datetime'];
    }
}
