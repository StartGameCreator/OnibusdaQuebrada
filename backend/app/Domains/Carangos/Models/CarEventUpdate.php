<?php

namespace App\Domains\Carangos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CarEventUpdate extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['car_event_id', 'kind', 'body'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }

    public function event(): BelongsTo
    {
        return $this->belongsTo(CarEvent::class, 'car_event_id');
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'body' => $this->body, 'created_at' => $this->created_at?->toIso8601String()];
    }
}
