<?php

namespace App\Domains\Mecanica\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico do agendamento (só acrescenta). */
class BookingEvent extends Model
{
    protected $table = 'me_booking_events';

    public $timestamps = false;

    protected $fillable = ['booking_id', 'user_id', 'actor', 'action', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
