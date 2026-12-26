<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Aviso ao cliente ou à oficina, com a situação real de cada canal. */
class Notification extends Model
{
    protected $table = 'me_notifications';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'booking_id', 'user_id', 'event', 'channel', 'title', 'body', 'link', 'status', 'error', 'sent_at', 'read_at', 'created_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
