<?php

namespace App\Domains\Communication\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ChatRoom extends Model
{
    public const SCOPES = ['company', 'line', 'city', 'terminal', 'official', 'custom'];

    protected $fillable = ['type', 'scope', 'scope_id', 'name', 'direct_key', 'only_admins_post', 'created_by', 'last_message_at'];

    protected function casts(): array
    {
        return ['only_admins_post' => 'boolean', 'last_message_at' => 'datetime'];
    }

    public function members(): HasMany
    {
        return $this->hasMany(ChatRoomMember::class);
    }

    public function users(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'chat_room_members')->withPivot('role', 'last_read_message_id', 'muted');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class);
    }

    public function memberOf(int $userId): ?ChatRoomMember
    {
        return $this->members()->where('user_id', $userId)->first();
    }
}
