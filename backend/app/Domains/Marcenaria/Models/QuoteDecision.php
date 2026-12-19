<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Decisão do cliente sobre uma versão da proposta (imutável). */
class QuoteDecision extends Model
{
    protected $table = 'mc_quote_decisions';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'quote_id', 'version', 'decision', 'signer_name', 'signer_document_masked', 'signer_document_hash', 'signer_email', 'message', 'content_hash', 'via', 'user_id', 'ip', 'user_agent', 'created_at'];

    protected function casts(): array
    {
        return ['signer_email' => 'encrypted', 'created_at' => 'datetime'];
    }
}
