<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentWebhook extends Model
{
    protected $table = 'mc_payment_webhooks';

    public const UPDATED_AT = null;

    protected $fillable = ['provider', 'request_id', 'topic', 'resource_id', 'signature_valid', 'payload', 'processed_at', 'error'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'signature_valid' => 'boolean', 'processed_at' => 'datetime'];
    }
}
