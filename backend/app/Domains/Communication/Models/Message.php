<?php

namespace App\Domains\Communication\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    protected $fillable = ['conversation_id', 'sender_user_id', 'sender_side', 'body', 'is_broadcast', 'is_quick_reply', 'is_automatic', 'read_at'];

    protected function casts(): array
    {
        return ['is_broadcast' => 'boolean', 'is_quick_reply' => 'boolean', 'is_automatic' => 'boolean', 'read_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_user_id');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->conversation_id,
            'sender_side' => $this->sender_side,
            'sender_name' => $this->is_automatic ? 'Aviso automático' : $this->sender?->name,
            'is_automatic' => $this->is_automatic,
            'body' => $this->body,
            'is_broadcast' => $this->is_broadcast,
            'is_quick_reply' => $this->is_quick_reply,
            'read_at' => $this->read_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
