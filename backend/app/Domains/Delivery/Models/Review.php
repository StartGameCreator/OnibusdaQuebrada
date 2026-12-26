<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $table = 'dl_reviews';

    protected $fillable = ['order_id', 'store_id', 'courier_id', 'user_id', 'scores', 'score', 'comment', 'courier_scores', 'courier_score', 'reply', 'replied_at', 'status'];

    protected function casts(): array
    {
        return ['scores' => 'array', 'courier_scores' => 'array', 'score' => 'integer', 'courier_score' => 'integer', 'replied_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }
}
