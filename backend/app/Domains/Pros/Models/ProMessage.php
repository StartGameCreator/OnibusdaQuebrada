<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProMessage extends Model
{
    protected $fillable = ['pro_thread_id', 'sender_id', 'body', 'kind'];

    public function thread(): BelongsTo
    {
        return $this->belongsTo(ProThread::class, 'pro_thread_id');
    }
}
