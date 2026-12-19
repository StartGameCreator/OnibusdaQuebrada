<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Review extends Model
{
    protected $table = 'bb_reviews';

    protected $fillable = ['appointment_id', 'shop_id', 'member_id', 'user_id', 'rating', 'comment', 'reply', 'replied_at', 'reports', 'hidden'];

    protected function casts(): array
    {
        return ['hidden' => 'boolean', 'replied_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
