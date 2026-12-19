<?php

namespace App\Domains\Pros\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProThread extends Model
{
    protected $fillable = ['pro_profile_id', 'client_id', 'pro_request_id', 'pro_order_id', 'subject', 'last_message_at', 'client_read_at', 'pro_read_at'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'client_read_at' => 'datetime', 'pro_read_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ProMessage::class);
    }

    public function sideOf(int $userId): ?string
    {
        return $userId === $this->client_id ? 'client' : ($userId === $this->profile?->user_id ? 'pro' : null);
    }
}
