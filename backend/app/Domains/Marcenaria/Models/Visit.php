<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Visit extends Model
{
    protected $table = 'mc_visits';

    protected $fillable = ['workshop_id', 'kind', 'order_id', 'quote_request_id', 'customer_user_id', 'starts_at', 'ends_at', 'address', 'status', 'notes', 'cancel_reason'];

    protected $hidden = ['address'];

    protected function casts(): array
    {
        return ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'address' => 'encrypted'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    /** O endereço só aparece para o cliente e para a equipe da marcenaria. */
    public function toApiArray(bool $withAddress): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind ?? 'technical', 'order_id' => $this->order_id, 'starts_at' => $this->starts_at->toIso8601String(), 'ends_at' => $this->ends_at->toIso8601String(), 'status' => $this->status,
            'notes' => $this->notes, 'cancel_reason' => $this->cancel_reason, 'quote_request_id' => $this->quote_request_id,
            'address' => $withAddress ? $this->address : null,
            'workshop' => $this->relationLoaded('workshop') && $this->workshop ? ['slug' => $this->workshop->slug, 'trade_name' => $this->workshop->trade_name] : null,
            'customer' => $this->relationLoaded('customer') && $this->customer ? ['name' => $this->customer->name] : null,
        ];
    }
}
