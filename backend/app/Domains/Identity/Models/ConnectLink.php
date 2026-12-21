<?php

namespace App\Domains\Identity\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Autorização da pessoa para entrar em um sistema externo com a conta Daquebrada (ADR-090). */
class ConnectLink extends Model
{
    protected $fillable = ['user_id', 'client', 'subject', 'consented_at', 'last_used_at', 'revoked_at'];

    protected function casts(): array
    {
        return ['consented_at' => 'datetime', 'last_used_at' => 'datetime', 'revoked_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function isActive(): bool
    {
        return $this->consented_at !== null && $this->revoked_at === null;
    }
}
