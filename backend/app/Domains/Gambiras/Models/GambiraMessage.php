<?php

namespace App\Domains\Gambiras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GambiraMessage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['gambira_chat_id', 'sender_id', 'kind', 'body', 'offer_cents', 'trade_listing_id', 'answer'];

    protected function casts(): array
    {
        return ['body' => 'encrypted', 'created_at' => 'datetime'];
    }

    public function tradeListing(): BelongsTo
    {
        return $this->belongsTo(GambiraListing::class, 'trade_listing_id');
    }

    public function toApiArray(): array
    {
        return [
            'id' => $this->id, 'chat_id' => $this->gambira_chat_id, 'sender_id' => $this->sender_id, 'kind' => $this->kind, 'body' => $this->body,
            'offer_cents' => $this->offer_cents, 'answer' => $this->answer,
            'trade_listing' => $this->trade_listing_id && $this->tradeListing ? $this->tradeListing->loadMissing(['photos', 'category', 'municipality:id,name,uf', 'region:id,name'])->card() : null,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
