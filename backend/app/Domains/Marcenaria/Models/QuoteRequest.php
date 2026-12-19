<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\Marcenaria\Support\McCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QuoteRequest extends Model
{
    protected $table = 'mc_quote_requests';

    protected $fillable = ['workshop_id', 'customer_user_id', 'customer_id', 'project_id', 'title', 'description', 'category', 'budget_range', 'municipality_id', 'neighborhood',
        'desired_date', 'status', 'lost_reason'];

    protected function casts(): array
    {
        return ['desired_date' => 'date'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class, 'workshop_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id, 'title' => $this->title, 'description' => $this->description, 'category' => $this->category, 'category_label' => McCatalog::FURNITURE[$this->category] ?? null,
            'budget_range' => $this->budget_range, 'budget_label' => McCatalog::BUDGET_RANGES[$this->budget_range] ?? null,
            'city' => $this->municipality ? $this->municipality->name.'/'.$this->municipality->uf : null, 'neighborhood' => $this->neighborhood,
            'desired_date' => $this->desired_date?->toDateString(), 'status' => $this->status, 'status_label' => McCatalog::LEAD_STATUS[$this->status] ?? $this->status,
            'lost_reason' => $this->lost_reason, 'created_at' => $this->created_at?->toIso8601String(),
            'workshop' => $this->relationLoaded('workshop') && $this->workshop ? ['id' => $this->workshop->id, 'slug' => $this->workshop->slug, 'trade_name' => $this->workshop->trade_name] : null,
            'customer' => $this->relationLoaded('customer') && $this->customer ? ['id' => $this->customer->id, 'name' => $this->customer->name, 'avatar' => $this->customer->avatar_url] : null,
        ];
    }
}
