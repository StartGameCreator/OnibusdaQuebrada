<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Renegociação de títulos vencidos. */
class FinRenegotiation extends Model
{
    protected $table = 'mc_fin_renegotiations';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'counterparty', 'original_ids', 'original_cents', 'new_total_cents', 'installments', 'note', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['original_ids' => 'array', 'created_at' => 'datetime'];
    }
}
