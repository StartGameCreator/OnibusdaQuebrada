<?php

namespace App\Domains\Delivery\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Histórico do pedido: só se acrescenta. */
class OrderEvent extends Model
{
    protected $table = 'dl_order_events';

    public $timestamps = false;

    protected $fillable = ['order_id', 'from_status', 'to_status', 'actor', 'user_id', 'note', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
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
