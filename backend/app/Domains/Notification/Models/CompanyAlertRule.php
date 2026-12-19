<?php

namespace App\Domains\Notification\Models;

use App\Domains\Transit\Models\Terminal;
use App\Domains\Transit\Models\TransitLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyAlertRule extends Model
{
    public const EVENTS = ['arrival', 'departure'];

    protected $fillable = [
        'company_id', 'name', 'event', 'terminal_id', 'transit_line_id', 'message',
        'notify_driver', 'notify_company', 'is_active', 'created_by', 'triggered_count', 'last_triggered_at',
    ];

    protected function casts(): array
    {
        return [
            'notify_driver' => 'boolean', 'notify_company' => 'boolean', 'is_active' => 'boolean',
            'last_triggered_at' => 'datetime',
        ];
    }

    public function terminal(): BelongsTo
    {
        return $this->belongsTo(Terminal::class);
    }

    public function line(): BelongsTo
    {
        return $this->belongsTo(TransitLine::class, 'transit_line_id');
    }
}
