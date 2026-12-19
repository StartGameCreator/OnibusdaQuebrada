<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    protected $table = 'mc_conversations';

    protected $fillable = ['workshop_id', 'customer_user_id', 'subject_type', 'subject_id', 'title', 'last_message_at', 'customer_unread', 'workshop_unread'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'conversation_id');
    }
}
