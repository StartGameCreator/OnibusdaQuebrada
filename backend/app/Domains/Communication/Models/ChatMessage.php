<?php

namespace App\Domains\Communication\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChatMessage extends Model
{
    use SoftDeletes;

    protected $fillable = ['chat_room_id', 'sender_id', 'kind', 'body', 'attachment_id', 'reply_to_id', 'is_announcement', 'removed_by'];

    protected function casts(): array
    {
        return ['is_announcement' => 'boolean'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(ChatRoom::class, 'chat_room_id');
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(MessageAttachment::class, 'attachment_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(ChatMessage::class, 'reply_to_id')->withTrashed();
    }

    public function toApiArray(?int $otherLastRead = null): array
    {
        $removed = $this->trashed();

        return [
            'id' => $this->id,
            'room_id' => $this->chat_room_id,
            'sender_id' => $this->sender_id,
            'sender_name' => $this->sender?->name,
            'kind' => $removed ? 'system' : $this->kind,
            'body' => $removed ? 'Mensagem removida pela moderação.' : $this->body,
            'attachment' => ! $removed && $this->attachment ? $this->attachment->toApiArray() : null,
            'reply_to' => $this->replyTo ? ['id' => $this->replyTo->id, 'body' => $this->replyTo->trashed() ? null : mb_substr((string) $this->replyTo->body, 0, 80), 'sender_name' => $this->replyTo->sender?->name] : null,
            'is_announcement' => $this->is_announcement,
            'read' => $otherLastRead !== null ? $otherLastRead >= $this->id : null,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
