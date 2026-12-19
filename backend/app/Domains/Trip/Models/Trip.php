<?php

namespace App\Domains\Trip\Models;

use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Percurso entre dois terminais, medido pelos check-out/check-in de GPS. */
class Trip extends Model
{
    protected $fillable = [
        'operational_session_id', 'vehicle_id', 'company_id', 'transit_line_id', 'line_variant_id',
        'origin_terminal_id', 'destination_terminal_id', 'departed_at', 'arrived_at', 'duration_s', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['departed_at' => 'datetime', 'arrived_at' => 'datetime', 'is_demo' => 'boolean', 'duration_s' => 'integer'];
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'transit_line_id');
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(LineVariant::class, 'line_variant_id');
    }

    public function origin(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'origin_terminal_id');
    }

    public function destination(): BelongsTo
    {
        return $this->belongsTo(Terminal::class, 'destination_terminal_id');
    }
}
