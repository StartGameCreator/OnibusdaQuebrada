<?php

namespace App\Domains\Messenger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MessengerConversation extends Model
{
    protected $fillable = ['pair_key', 'user_a_id', 'user_b_id', 'has_teen', 'last_message_id', 'last_message_at'];

    protected function casts(): array
    {
        return ['has_teen' => 'boolean', 'last_message_at' => 'datetime'];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessengerMessage::class);
    }

    public function hasUser(int $userId): bool
    {
        return $this->user_a_id === $userId || $this->user_b_id === $userId;
    }

    public function otherId(int $me): int
    {
        return $this->user_a_id === $me ? $this->user_b_id : $this->user_a_id;
    }
}
