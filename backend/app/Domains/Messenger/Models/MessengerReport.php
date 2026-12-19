<?php

namespace App\Domains\Messenger\Models;

use Illuminate\Database\Eloquent\Model;

class MessengerReport extends Model
{
    public const REASONS = ['harassment', 'spam', 'scam', 'minor_safety', 'hate', 'other'];

    protected $fillable = ['reporter_id', 'reported_user_id', 'messenger_message_id', 'reason', 'details', 'evidence', 'status', 'reviewed_by', 'reviewed_at', 'resolution'];

    protected function casts(): array
    {
        return ['evidence' => 'array', 'reviewed_at' => 'datetime'];
    }
}
