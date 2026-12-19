<?php

namespace App\Domains\Events\Models;

use App\Domains\Events\Support\EventCatalog;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Evento da agenda. */
class EvEvent extends Model
{
    protected $table = 'ev_events';

    protected $fillable = ['slug', 'title', 'description', 'starts_at', 'ends_at', 'venue', 'address', 'municipality_id', 'lat', 'lng', 'price_text', 'ticket_url', 'genres', 'age_rating', 'flyer_media_id', 'partner_id', 'created_by', 'status', 'review_note', 'featured', 'views'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'genres' => 'array', 'featured' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function flyer(): BelongsTo
    {
        return $this->belongsTo(EvMedia::class, 'flyer_media_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(EvPartner::class);
    }

    public function coverages(): HasMany
    {
        return $this->hasMany(EvCoverage::class, 'event_id');
    }

    public function scopePublished($q)
    {
        return $q->whereIn('status', ['published', 'cancelled']);
    }

    public function card(): array
    {
        $tz = config('onibus.pros.timezone', 'America/Sao_Paulo');

        return [
            'id' => $this->id, 'slug' => $this->slug, 'title' => $this->title, 'status' => $this->status, 'cancelled' => $this->status === 'cancelled',
            'starts_at' => $this->starts_at?->setTimezone($tz)->toIso8601String(), 'ends_at' => $this->ends_at?->setTimezone($tz)->toIso8601String(),
            'venue' => $this->venue, 'city' => $this->municipality ? "{$this->municipality->name} - {$this->municipality->uf}" : null, 'municipality_id' => $this->municipality_id,
            'price_text' => $this->price_text, 'genres' => collect($this->genres ?? [])->map(fn ($g) => ['slug' => $g, 'name' => EventCatalog::GENRES[$g] ?? $g])->values(),
            'age_rating' => $this->age_rating, 'flyer' => $this->flyer?->visible() ? $this->flyer->toApiArray() : null, 'featured' => $this->featured,
            'partner' => $this->partner?->approved() ? ['name' => $this->partner->name, 'slug' => $this->partner->slug] : null, 'url_path' => "/evento/{$this->slug}",
        ];
    }
}
