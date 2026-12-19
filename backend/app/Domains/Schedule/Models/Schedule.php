<?php

namespace App\Domains\Schedule\Models;

use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Schedule extends Model
{
    protected $fillable = [
        'line_variant_id', 'service_calendar_id', 'terminal_id', 'departure_time', 'note',
        'source', 'source_reference', 'source_updated_at', 'validation_status', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['is_demo' => 'boolean', 'source_updated_at' => 'datetime'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(LineVariant::class, 'line_variant_id');
    }

    public function calendar(): BelongsTo
    {
        return $this->belongsTo(ServiceCalendar::class, 'service_calendar_id');
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }
}
