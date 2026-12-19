<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Link público protegido da proposta (só o hash do token é guardado). */
class QuoteLink extends Model
{
    protected $table = 'mc_quote_links';

    protected $fillable = ['workshop_id', 'quote_id', 'token_hash', 'expires_at', 'revoked_at', 'views', 'last_viewed_at', 'created_by'];

    protected function casts(): array
    {
        return ['expires_at' => 'datetime', 'revoked_at' => 'datetime', 'last_viewed_at' => 'datetime'];
    }
}
