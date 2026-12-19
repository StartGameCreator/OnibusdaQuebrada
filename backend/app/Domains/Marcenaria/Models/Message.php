<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Message extends Model
{
    protected $table = 'mc_messages';

    public const UPDATED_AT = null;

    protected $fillable = ['conversation_id', 'sender_user_id', 'sender_side', 'kind', 'body', 'attachment_path', 'attachment_mime', 'attachment_bytes', 'meta'];

    protected $hidden = ['attachment_path'];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'side' => $this->sender_side, 'kind' => $this->kind, 'body' => $this->body, 'meta' => $this->meta, 'at' => $this->created_at?->toIso8601String(),
            'attachment' => $this->attachment_path ? ['mime' => $this->attachment_mime, 'bytes' => $this->attachment_bytes, 'name' => $this->meta['name'] ?? null] : null];
    }
}
