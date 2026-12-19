<?php

namespace App\Domains\Barbearia\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Post extends Model
{
    protected $table = 'bb_posts';

    protected $fillable = ['user_id', 'shop_id', 'member_id', 'appointment_id', 'verified', 'path', 'widths', 'width', 'height', 'placeholder', 'caption', 'tags', 'likes_count', 'comments_count', 'reports', 'status'];

    protected function casts(): array
    {
        return ['widths' => 'array', 'tags' => 'array', 'verified' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
