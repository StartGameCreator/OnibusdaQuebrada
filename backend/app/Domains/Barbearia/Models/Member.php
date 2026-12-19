<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Member extends Model
{
    protected $table = 'bb_members';

    protected $fillable = ['shop_id', 'user_id', 'invited_email', 'role', 'status', 'display_name', 'bio', 'photo_path', 'takes_bookings', 'schedule', 'service_bp', 'product_bp', 'position'];

    protected function casts(): array
    {
        return ['schedule' => 'array', 'takes_bookings' => 'boolean'];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
