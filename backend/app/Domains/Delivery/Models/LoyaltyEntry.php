<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pontos por loja: saldo é a soma dos lançamentos. */
class LoyaltyEntry extends Model
{
    protected $table = 'dl_loyalty';

    public $timestamps = false;

    protected $fillable = ['store_id', 'user_id', 'order_id', 'kind', 'points', 'created_at'];

    protected function casts(): array
    {
        return ['points' => 'integer', 'created_at' => 'datetime'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }
}
