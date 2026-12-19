<?php

namespace App\Domains\Gambiras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GambiraChat extends Model
{
    protected $fillable = ['gambira_listing_id', 'buyer_id', 'seller_id', 'buyer_read_id', 'seller_read_id', 'last_message_id', 'last_message_at', 'deal_closed_at', 'buyer_archived', 'seller_archived'];

    protected function casts(): array
    {
        return ['last_message_at' => 'datetime', 'deal_closed_at' => 'datetime', 'buyer_archived' => 'boolean', 'seller_archived' => 'boolean'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(GambiraListing::class, 'gambira_listing_id');
    }

    public function hasUser(int $id): bool
    {
        return $this->buyer_id === $id || $this->seller_id === $id;
    }

    public function otherId(int $me): int
    {
        return $this->buyer_id === $me ? $this->seller_id : $this->buyer_id;
    }

    public function role(int $me): string
    {
        return $this->seller_id === $me ? 'seller' : 'buyer';
    }
}
