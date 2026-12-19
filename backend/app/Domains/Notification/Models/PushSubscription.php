<?php

namespace App\Domains\Notification\Models;

use Illuminate\Database\Eloquent\Model;

class PushSubscription extends Model
{
    protected $fillable = ['device_hash', 'user_id', 'endpoint', 'public_key', 'auth_token', 'last_used_at'];

    protected $hidden = ['device_hash', 'public_key', 'auth_token'];

    protected function casts(): array
    {
        return ['last_used_at' => 'datetime'];
    }
}
