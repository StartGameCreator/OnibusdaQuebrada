<?php

namespace App\Domains\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pedido de remoção de foto (LGPD). O contato fica criptografado. */
class EvRemoval extends Model
{
    protected $table = 'ev_removals';

    protected $fillable = ['ev_media_id', 'user_id', 'name', 'contact', 'reason', 'message', 'status', 'handled_by', 'handled_at', 'ip_hash'];

    protected function casts(): array
    {
        return ['contact' => 'encrypted', 'handled_at' => 'datetime'];
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(EvMedia::class, 'ev_media_id');
    }
}
