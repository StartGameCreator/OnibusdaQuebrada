<?php

namespace App\Domains\Messenger\Models;

use Illuminate\Database\Eloquent\Model;

class MessengerConversationState extends Model
{
    public $timestamps = false;

    protected $fillable = ['messenger_conversation_id', 'user_id', 'last_read_message_id', 'cleared_before_id', 'archived', 'muted_until'];

    protected function casts(): array
    {
        return ['archived' => 'boolean', 'muted_until' => 'datetime'];
    }
}
