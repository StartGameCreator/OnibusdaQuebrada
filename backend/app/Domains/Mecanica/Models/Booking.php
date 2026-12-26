<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Agendamento. Dados do cliente e do problema ficam criptografados. */
class Booking extends Model
{
    protected $table = 'me_bookings';

    protected $fillable = ['code', 'token_hash', 'request_key', 'workshop_id', 'service_id', 'category_id', 'service_name', 'customer_user_id', 'customer_name', 'customer_phone', 'phone_hash', 'customer_whatsapp', 'customer_email', 'vehicle_make', 'vehicle_model', 'vehicle_year', 'vehicle_plate', 'vehicle_km', 'problem', 'notes', 'starts_at', 'ends_at', 'status', 'source', 'reason', 'closed_by', 'confirmed_at', 'done_at', 'reminded_at', 'consent_at', 'anonymized_at', 'sync_status', 'google_event_id', 'google_calendar_id', 'sync_note', 'external_starts_at', 'external_ends_at', 'sync_attempts', 'synced_at'];

    protected function casts(): array
    {
        return ['customer_name' => 'encrypted', 'customer_phone' => 'encrypted', 'customer_whatsapp' => 'encrypted', 'customer_email' => 'encrypted', 'vehicle_plate' => 'encrypted', 'problem' => 'encrypted', 'notes' => 'encrypted',
            'starts_at' => 'datetime', 'ends_at' => 'datetime', 'confirmed_at' => 'datetime', 'done_at' => 'datetime', 'reminded_at' => 'datetime', 'consent_at' => 'datetime', 'anonymized_at' => 'datetime',
            'external_starts_at' => 'datetime', 'external_ends_at' => 'datetime', 'synced_at' => 'datetime'];
    }

    /** Situações que seguram o horário na agenda. */
    public const HOLDS = ['pending', 'confirmed', 'in_service'];

    protected $hidden = ['token_hash', 'request_key', 'phone_hash', 'customer_name', 'customer_phone', 'customer_whatsapp', 'customer_email', 'vehicle_plate', 'problem', 'notes'];

    public function vehicle(): string
    {
        return trim(implode(' ', array_filter([$this->vehicle_make, $this->vehicle_model, $this->vehicle_year])));
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function resources(): BelongsToMany
    {
        return $this->belongsToMany(Resource::class, 'me_booking_resource');
    }

    public function events(): HasMany
    {
        return $this->hasMany(BookingEvent::class)->orderBy('id');
    }
}
