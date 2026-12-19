<?php

namespace App\Domains\Communication\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ChatRoomMember extends Model
{
    protected $fillable = ['chat_room_id', 'user_id', 'role', 'last_read_message_id', 'muted'];

    protected function casts(): array
    {
        return ['muted' => 'boolean'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoom::class, 'chat_room_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
