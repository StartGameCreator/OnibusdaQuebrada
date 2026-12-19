<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\AdministrativeRegion;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureShow extends Model
{
    protected $fillable = ['culture_profile_id', 'title', 'starts_at', 'venue', 'address', 'municipality_id', 'administrative_region_id', 'lat', 'lng', 'free', 'ticket_info', 'ticket_url', 'status', 'going_count'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'free' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CultureProfile::class, 'culture_profile_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(AdministrativeRegion::class, 'administrative_region_id');
    }

    public function card(): array
    {
        $p = $this->profile;

        return [
            'id' => $this->id, 'title' => $this->title, 'starts_at' => $this->starts_at?->toIso8601String(), 'venue' => $this->venue, 'address' => $this->address,
            'region' => $this->region?->name, 'municipality' => $this->municipality?->name, 'municipality_id' => $this->municipality_id, 'uf' => $this->municipality?->uf, 'lat' => $this->lat, 'lng' => $this->lng,
            'free' => $this->free, 'ticket_info' => $this->ticket_info, 'ticket_url' => $this->ticket_url, 'status' => $this->status, 'going_count' => $this->going_count,
            'past' => (bool) $this->starts_at?->lt(now()->subHours(5)),
            'artist' => $p ? ['name' => $p->name, 'url_path' => "/@{$p->slug}", 'avatar' => $p->avatar?->status === 'ready' ? $p->avatar->toApiArray()['thumb'] : null, 'kind_label' => CultureCatalog::KINDS[$p->kind] ?? null] : null,
        ];
    }
}
