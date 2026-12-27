<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Acerto entre loja e plataforma. O valor não se edita: correção é outro lançamento. */
class LedgerEntry extends Model
{
    protected $table = 'dl_ledger';

    protected $fillable = ['store_id', 'order_id', 'kind', 'amount_cents', 'status', 'note', 'settled_at', 'settled_by'];

    protected function casts(): array
    {
        return ['amount_cents' => 'integer', 'settled_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
