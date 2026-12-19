<?php

namespace App\Domains\Meetings\Models;

use App\Domains\Identity\Models\User;
use App\Domains\News\Models\NewsArticle;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Meeting extends Model
{
    protected $fillable = [
        'title', 'agenda', 'organizer_id', 'news_article_id', 'starts_at', 'ends_at', 'status', 'is_instant',
        'meet_url', 'meet_code', 'google_event_id', 'google_event_link', 'notes', 'notes_version', 'notes_updated_by', 'summary',
    ];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'is_instant' => 'boolean'];
    }

    public function organizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'organizer_id');
    }

    public function article(): BelongsTo
    {
        return $this->belongsTo(NewsArticle::class, 'news_article_id');
    }

    public function participants(): HasMany
    {
        return $this->hasMany(MeetingParticipant::class);
    }

    public function tasks(): HasMany
    {
        return $this->hasMany(MeetingTask::class)->orderBy('done')->orderBy('id');
    }

    /** Agora: de 10 min antes do início até o fim, se não cancelada. */
    public function phase(): string
    {
        if ($this->status === 'canceled') {
            return 'canceled';
        }
        if (now()->lt($this->starts_at->copy()->subMinutes(10))) {
            return 'upcoming';
        }

        return now()->lte($this->ends_at) ? 'live' : 'ended';
    }

    public function isMember(User $u): bool
    {
        return $this->organizer_id === $u->id || $this->participants()->where('user_id', $u->id)->exists();
    }
}
