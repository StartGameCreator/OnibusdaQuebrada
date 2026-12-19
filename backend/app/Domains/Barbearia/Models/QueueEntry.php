<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class QueueEntry extends Model
{
    protected $table = 'bb_queue_entries';

    protected $fillable = ['shop_id', 'day', 'number', 'token', 'customer_user_id', 'customer_name', 'service_id', 'preferred_member_id', 'member_id', 'status', 'called_at', 'started_at', 'finished_at'];

    protected function casts(): array
    {
        return ['customer_name' => 'encrypted', 'day' => 'date:Y-m-d', 'called_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
