<?php

namespace App\Domains\Notification\Models;

use App\Domains\Transit\Models\BusStop;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PassengerAlert extends Model
{
    protected $fillable = [
        'device_hash', 'terminal_id', 'bus_stop_id', 'minutes_before', 'last_notified_vehicle_id', 'event', 'transit_line_id', 'destination', 'repeat',
        'active_until', 'is_active', 'triggered_count', 'last_triggered_at',
    ];

    protected $hidden = ['device_hash'];

    protected function casts(): array
    {
        return ['repeat' => 'boolean', 'is_active' => 'boolean', 'active_until' => 'datetime', 'last_triggered_at' => 'datetime'];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function stop(): BelongsTo
    {
        return $this->belongsTo(BusStop::class, 'bus_stop_id');
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'transit_line_id');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id,
            'terminal_id' => $this->terminal_id,
            'terminal' => $this->terminal?->name,
            'bus_stop_id' => $this->bus_stop_id,
            'stop' => $this->stop?->name,
            'minutes_before' => $this->minutes_before,
            'event' => $this->event,
            'line_id' => $this->transit_line_id,
            'line_code' => $this->line?->code,
            'destination' => $this->destination,
            'repeat' => $this->repeat,
            'active' => $this->is_active && $this->active_until->isFuture(),
            'active_until' => $this->active_until->toIso8601ZuluString(),
            'triggered_count' => $this->triggered_count,
            'last_triggered_at' => $this->last_triggered_at?->toIso8601ZuluString(),
        ];
    }
}
