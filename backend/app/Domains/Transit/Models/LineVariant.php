<?php

namespace App\Domains\Transit\Models;

use App\Domains\Schedule\Models\Schedule;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LineVariant extends Model
{
    /** Letreiro das linhas circulares, que têm um sentido só. */
    public const CIRCULAR = 'Circular';

    protected $fillable = [
        'transit_line_id', 'direction', 'origin', 'destination', 'headsign',
        'origin_terminal_id', 'destination_terminal_id', 'route_geojson', 'itinerary_text',
        'route_source', 'route_trips', 'route_updated_at',
    ];

    protected $hidden = ['route_geojson'];

    protected function casts(): array
    {
        return ['direction' => 'integer', 'route_geojson' => 'array', 'route_updated_at' => 'datetime'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'transit_line_id');
    }

    public function originTerminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'origin_terminal_id');
    }

    public function destinationTerminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'destination_terminal_id');
    }

    /** Pontos do sentido, em ordem de passagem. */
    public function stops(): BelongsToMany
    {
        return $this->belongsToMany(BusStop::class, 'route_stops')
            ->withPivot('sequence')
            ->withTimestamps()
            ->orderByPivot('sequence');
    }

    public function schedules(): HasMany
    {
        return $this->hasMany(Schedule::class);
    }

    public function directionLabel(): string
    {
        return $this->headsign === self::CIRCULAR ? self::CIRCULAR : ($this->direction === 0 ? 'Ida' : 'Volta');
    }
}
