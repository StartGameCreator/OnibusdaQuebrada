<?php

namespace App\Domains\Messenger\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Mensagem do Messenger. O texto fica criptografado no banco (APP_KEY). */
class MessengerMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['messenger_conversation_id', 'sender_id', 'body', 'edited_at', 'deleted_at'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'edited_at' => 'datetime', 'deleted_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(MessengerConversation::class, 'messenger_conversation_id');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->messenger_conversation_id,
            'sender_id' => $this->sender_id,
            'body' => $this->deleted_at ? null : $this->body,
            'deleted' => (bool) $this->deleted_at,
            'edited' => (bool) $this->edited_at,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
