<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Notice extends Model
{
    protected $table = 'dl_notices';

    public $timestamps = false;

    protected $fillable = ['user_id', 'order_id', 'area', 'event', 'channel', 'title', 'body', 'link', 'status', 'error', 'sent_at', 'read_at', 'created_at'];

    protected function casts(): array
    {
        return ['sent_at' => 'datetime', 'read_at' => 'datetime', 'created_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
