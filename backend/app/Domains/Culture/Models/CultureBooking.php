<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureBooking extends Model
{
    protected $fillable = ['culture_profile_id', 'user_id', 'event_type', 'event_date', 'municipality_id', 'venue', 'audience', 'duration_min', 'budget_cents', 'message',
        'contact_name', 'contact_phone', 'contact_email', 'status', 'reply', 'quote_cents', 'replied_at', 'read_at'];

    protected function casts(): array
    {
        return ['contact_phone' => 'encrypted', 'event_date' => 'date', 'replied_at' => 'datetime', 'read_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CultureProfile::class, 'culture_profile_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** Contato de quem pediu só vai para o artista (quem recebe). */
    public function toApiArray(bool $forArtist): array
    {
        return [
            'id' => $this->id, 'status' => $this->status, 'event_type' => $this->event_type, 'event_type_label' => CultureCatalog::EVENT_TYPES[$this->event_type] ?? $this->event_type,
            'event_date' => $this->event_date?->toDateString(), 'municipality' => $this->municipality?->name, 'venue' => $this->venue, 'audience' => $this->audience,
            'duration_min' => $this->duration_min, 'budget_cents' => $this->budget_cents, 'message' => $this->message, 'reply' => $this->reply, 'quote_cents' => $this->quote_cents,
            'replied_at' => $this->replied_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(), 'read' => (bool) $this->read_at,
            'artist' => $this->profile ? ['name' => $this->profile->name, 'url_path' => "/@{$this->profile->slug}"] : null,
            'contact' => $forArtist ? ['name' => $this->contact_name, 'phone' => $this->contact_phone, 'email' => $this->contact_email] : null,
        ];
    }
}
