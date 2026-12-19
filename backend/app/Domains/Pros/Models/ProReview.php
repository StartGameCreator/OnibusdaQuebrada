<?php

namespace App\Domains\Pros\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProReview extends Model
{
    protected $fillable = ['pro_order_id', 'pro_profile_id', 'client_id', 'rating', 'criteria', 'comment', 'reply', 'replied_at', 'would_hire_again', 'status', 'hidden_reason'];

    protected function casts(): array
    {
        return ['criteria' => 'array', 'replied_at' => 'datetime', 'would_hire_again' => 'boolean'];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ProOrder::class, 'pro_order_id');
    }

    public function card(): array
    {
        $n = Str::of((string) $this->client?->name)->trim()->explode(' ');
        $who = trim(($n->first() ?? 'Cliente').' '.($n->count() > 1 ? mb_substr((string) $n->last(), 0, 1).'.' : ''));

        return ['id' => $this->id, 'rating' => $this->rating, 'criteria' => $this->criteria ?? [], 'comment' => $this->comment, 'reply' => $this->reply, 'would_hire_again' => $this->would_hire_again,
            'client' => $who, 'service' => $this->order?->title, 'verified_hire' => true, 'created_at' => $this->created_at?->toIso8601String(), 'replied_at' => $this->replied_at?->toIso8601String()];
    }
}
