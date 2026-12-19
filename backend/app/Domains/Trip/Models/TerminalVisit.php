<?php

namespace App\Domains\Trip\Models;

use App\Domains\Fleet\Models\Vehicle;
use App\Domains\Transit\Models\LineVariant;
use App\Domains\Transit\Models\Terminal;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Check-in (chegada) e check-out (saída) de um veículo num terminal/rodoviária. */
class TerminalVisit extends Model
{
    protected $fillable = [
        'operational_session_id', 'vehicle_id', 'company_id', 'terminal_id', 'line_variant_id',
        'arrived_at', 'departed_at', 'is_demo',
    ];

    protected function casts(): array
    {
        return ['arrived_at' => 'datetime', 'departed_at' => 'datetime', 'is_demo' => 'boolean'];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(LineVariant::class, 'line_variant_id');
    }
}
