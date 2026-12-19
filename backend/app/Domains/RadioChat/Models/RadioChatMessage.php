<?php

namespace App\Domains\RadioChat\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadioChatMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['radio_chat_room_id', 'user_id', 'reply_to_id', 'body', 'is_hidden', 'hidden_reason', 'hidden_by'];

    protected function casts(): array
    {
        return ['is_hidden' => 'boolean', 'created_at' => 'datetime'];
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(RadioChatRoom::class, 'radio_chat_room_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(RadioChatProfile::class, 'user_id', 'user_id');
    }

    public function replyTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reply_to_id');
    }

    /** Formato público: apelido e cor, nunca o id do usuário nem o nome real. */
    public function toApiArray(bool $isMine = false, bool $forModerator = false): array
    {
        $data = [
            'id' => $this->id,
            'room' => $this->room?->slug,
            'nickname' => $this->profile?->nickname ?? 'ouvinte',
            'color' => $this->profile?->color ?? '#FFD500',
            'body' => $this->is_hidden ? null : $this->body,
            'hidden' => $this->is_hidden,
            'reply_to' => $this->replyTo ? [
                'id' => $this->replyTo->id,
                'nickname' => $this->replyTo->profile?->nickname,
                'body' => $this->replyTo->is_hidden ? null : mb_substr($this->replyTo->body, 0, 80),
            ] : null,
            'mine' => $isMine,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
        if ($forModerator) {
            $data['author_id'] = $this->user_id;
            $data['original_body'] = $this->body;
            $data['hidden_reason'] = $this->hidden_reason;
        }

        return $data;
    }
}
