<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Avaliação: só de pedido concluído (reputação baseada em serviço efetivamente contratado). */
class Review extends Model
{
    protected $table = 'mc_reviews';

    protected $fillable = ['workshop_id', 'order_id', 'customer_user_id', 'rating', 'quality', 'punctuality', 'communication', 'comment', 'reply', 'replied_at', 'status'];

    protected function casts(): array
    {
        return ['replied_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_user_id');
    }

    public function toApiArray(): array
    {
        $name = trim((string) $this->customer?->name);
        $parts = preg_split('/\s+/', $name) ?: [];

        return [
            'id' => $this->id, 'rating' => $this->rating, 'quality' => $this->quality, 'punctuality' => $this->punctuality, 'communication' => $this->communication,
            'comment' => $this->comment, 'reply' => $this->reply, 'replied_at' => $this->replied_at?->toIso8601String(), 'created_at' => $this->created_at?->toIso8601String(),
            'customer' => ($parts[0] ?? 'Cliente').(isset($parts[1]) ? ' '.mb_substr(end($parts), 0, 1).'.' : ''), 'verified_purchase' => true,
        ];
    }
}
