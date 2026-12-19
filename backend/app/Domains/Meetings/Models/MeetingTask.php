<?php

namespace App\Domains\Meetings\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MeetingTask extends Model
{
    protected $fillable = ['meeting_id', 'text', 'assignee_id', 'due_on', 'done', 'created_by'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'done' => 'boolean'];
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assignee_id');
    }
}
