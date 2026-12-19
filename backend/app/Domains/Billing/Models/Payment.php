<?php

namespace App\Domains\Billing\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = [
        'invoice_id', 'provider', 'provider_ref', 'method', 'status', 'amount_cents', 'pix_copy_paste', 'pix_qr_base64',
        'boleto_url', 'boleto_barcode', 'checkout_url', 'raw', 'confirmed_at',
    ];

    protected $hidden = ['raw'];

    protected function casts(): array
    {
        return ['raw' => 'array', 'confirmed_at' => 'datetime'];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
