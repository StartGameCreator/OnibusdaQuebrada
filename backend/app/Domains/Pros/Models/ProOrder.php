<?php

namespace App\Domains\Pros\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

class ProOrder extends Model
{
    protected $fillable = ['pro_profile_id', 'client_id', 'source', 'pro_request_id', 'pro_quote_id', 'pro_service_id', 'title', 'details', 'price_cents', 'starts_at', 'ends_at', 'address', 'municipality_id',
        'status', 'accepted_at', 'pro_done_at', 'client_done_at', 'cancelled_by', 'cancel_reason', 'in_history'];

    protected $hidden = ['address'];

    protected function casts(): array
    {
        return ['address' => 'encrypted', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'accepted_at' => 'datetime', 'pro_done_at' => 'datetime', 'client_done_at' => 'datetime', 'in_history' => 'boolean'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(ProReview::class);
    }

    public function request(): BelongsTo
    {
        return $this->belongsTo(ProRequest::class, 'pro_request_id');
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(ProService::class, 'pro_service_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public const STATUS = ['requested' => 'Aguardando o profissional', 'accepted' => 'Combinado', 'declined' => 'Recusado', 'cancelled' => 'Cancelado', 'done' => 'Concluído'];

    /** $side: pro | client. O endereço só aparece para o profissional depois de aceitar. */
    public function card(string $side): array
    {
        $first = Str::of((string) $this->client?->name)->trim()->explode(' ')->first();

        return [
            ...$this->only(['id', 'source', 'title', 'details', 'price_cents', 'status', 'pro_request_id', 'pro_service_id']),
            'status_label' => self::STATUS[$this->status] ?? $this->status,
            'starts_at' => $this->starts_at?->toIso8601String(), 'ends_at' => $this->ends_at?->toIso8601String(),
            'accepted_at' => $this->accepted_at?->toIso8601String(), 'pro_done' => (bool) $this->pro_done_at, 'client_done' => (bool) $this->client_done_at,
            'municipality' => $this->municipality?->name, 'cancel_reason' => $this->cancel_reason,
            'address' => $side === 'client' || in_array($this->status, ['accepted', 'done'], true) ? $this->address : null,
            'pro' => $side === 'client' ? $this->profile?->card() : null,
            'client_first_name' => $side === 'pro' ? ($first ?: 'Cliente') : null,
            'in_history' => $this->in_history,
            'reviewed' => $this->relationLoaded('review') ? (bool) $this->review : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
