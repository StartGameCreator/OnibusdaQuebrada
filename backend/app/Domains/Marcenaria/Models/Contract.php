<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Contrato gerado (texto congelado com hash) e aceite eletrônico registrado. */
class Contract extends Model
{
    protected $table = 'mc_contracts';

    protected $fillable = ['workshop_id', 'code', 'template_id', 'template_version', 'quote_id', 'order_id', 'customer_id', 'kind', 'title', 'body', 'content_hash', 'status', 'token_hash', 'link_expires_at', 'signer_name', 'signer_document_masked', 'signer_ip', 'signer_user_agent', 'signature_provider', 'provider_envelope_id', 'sent_at', 'signed_at', 'cancelled_at', 'cancel_reason', 'created_by'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'CT-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['link_expires_at' => 'datetime', 'sent_at' => 'datetime', 'signed_at' => 'datetime', 'cancelled_at' => 'datetime'];
    }
}
