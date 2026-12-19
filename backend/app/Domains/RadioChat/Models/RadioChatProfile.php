<?php

namespace App\Domains\RadioChat\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Identidade pública no chat: só o apelido aparece (nunca nome, e-mail ou foto do Google). */
class RadioChatProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = ['user_id', 'nickname', 'color', 'rules_accepted_at', 'age_confirmed_at', 'muted_until', 'banned_at', 'ban_reason'];

    protected function casts(): array
    {
        return ['rules_accepted_at' => 'datetime', 'age_confirmed_at' => 'datetime', 'muted_until' => 'datetime', 'banned_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isMuted(): bool
    {
        return $this->muted_until !== null && $this->muted_until->isFuture();
    }

    public function isBanned(): bool
    {
        return $this->banned_at !== null;
    }

    public function toApiArray(): array
    {
        return [
            'nickname' => $this->nickname,
            'color' => $this->color,
            'rules_accepted' => $this->rules_accepted_at !== null,
            'age_confirmed' => $this->age_confirmed_at !== null,
            'muted_until' => $this->isMuted() ? $this->muted_until->toIso8601ZuluString() : null,
            'banned' => $this->isBanned(),
        ];
    }
}
