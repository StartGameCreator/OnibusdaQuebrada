<?php

namespace App\Domains\AI\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiCredential extends Model
{
    protected $fillable = ['user_id', 'mode', 'google_email', 'refresh_token', 'access_token', 'access_expires_at', 'api_key', 'scopes', 'last_used_at'];

    protected $hidden = ['refresh_token', 'access_token', 'api_key'];

    protected function casts(): array
    {
        return [
            'refresh_token' => 'encrypted', 'access_token' => 'encrypted', 'api_key' => 'encrypted',
            'access_expires_at' => 'datetime', 'last_used_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
