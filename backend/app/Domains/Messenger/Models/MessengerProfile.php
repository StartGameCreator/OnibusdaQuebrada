<?php

namespace App\Domains\Messenger\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MessengerProfile extends Model
{
    protected $primaryKey = 'user_id';

    public $incrementing = false;

    protected $fillable = [
        'user_id', 'display_name', 'headline', 'city', 'show_photo', 'age_band', 'age_declared_at', 'terms_accepted_at',
        'discoverable', 'show_online', 'show_app', 'show_listening', 'status_text', 'banned_at', 'ban_reason',
    ];

    protected function casts(): array
    {
        return [
            'show_photo' => 'boolean', 'discoverable' => 'boolean', 'show_online' => 'boolean', 'show_app' => 'boolean',
            'show_listening' => 'boolean', 'age_declared_at' => 'datetime', 'terms_accepted_at' => 'datetime', 'banned_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isTeen(): bool
    {
        return $this->age_band === 'teen';
    }

    /** Cartão público mínimo (o que qualquer conta do Messenger pode ver na busca/convite). */
    public function card(): array
    {
        return [
            'user_id' => $this->user_id,
            'name' => $this->display_name,
            'headline' => $this->headline,
            'city' => $this->city,
            'photo_url' => $this->show_photo ? $this->user?->avatar_url : null,
        ];
    }
}
