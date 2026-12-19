<?php

namespace App\Domains\Events\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Learning\Services\CourseVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cobertura de festa: reportagem, vídeo e galeria. */
class EvCoverage extends Model
{
    protected $table = 'ev_coverages';

    protected $fillable = ['slug', 'title', 'subtitle', 'body', 'event_id', 'venue', 'municipality_id', 'happened_on', 'video_provider', 'video_ref', 'cover_media_id', 'partner_id', 'photographer_credit', 'created_by', 'status', 'review_note', 'reviewed_by', 'published_at', 'featured', 'comments_enabled', 'views', 'likes_count', 'comments_count', 'photos_count'];

    protected function casts(): array
    {
        return ['happened_on' => 'date', 'published_at' => 'datetime', 'featured' => 'boolean', 'comments_enabled' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(EvEvent::class, 'event_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(EvPartner::class);
    }

    public function cover(): BelongsTo
    {
        return $this->belongsTo(EvMedia::class, 'cover_media_id');
    }

    public function scopePublished($q)
    {
        return $q->where('status', 'published')->whereNotNull('published_at')->where('published_at', '<=', now());
    }

    public function video(): ?array
    {
        return $this->video_provider && $this->video_ref ? CourseVideo::toArray($this->video_provider, $this->video_ref) : null;
    }

    public function card(): array
    {
        $cover = $this->cover?->visible() ? $this->cover : null;

        return [
            'id' => $this->id, 'slug' => $this->slug, 'title' => $this->title, 'subtitle' => $this->subtitle, 'venue' => $this->venue,
            'city' => $this->municipality ? "{$this->municipality->name} - {$this->municipality->uf}" : null, 'municipality_id' => $this->municipality_id,
            'happened_on' => $this->happened_on?->toDateString(), 'published_at' => $this->published_at?->toIso8601String(),
            'cover' => $cover?->toApiArray(), 'has_video' => (bool) $this->video_provider, 'video_thumb' => $this->video()['thumbnail_url'] ?? null,
            'photos_count' => $this->photos_count, 'likes' => $this->likes_count, 'comments' => $this->comments_count, 'views' => $this->views, 'featured' => $this->featured,
            'credit' => $this->partner?->approved() ? $this->partner->name : $this->photographer_credit,
            'partner' => $this->partner?->approved() ? ['name' => $this->partner->name, 'slug' => $this->partner->slug] : null,
            'url_path' => "/cobertura/{$this->slug}",
        ];
    }
}
