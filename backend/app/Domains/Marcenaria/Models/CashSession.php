<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Turno de caixa: abertura, movimentos e fechamento com conferência. */
class CashSession extends Model
{
    protected $table = 'mc_cash_sessions';

    protected $fillable = ['workshop_id', 'register_id', 'opened_by', 'opened_at', 'opening_cents', 'closed_by', 'closed_at', 'expected_cents', 'counted_cents', 'difference_cents', 'count_detail', 'summary', 'justification', 'status'];

    protected function casts(): array
    {
        return ['opened_at' => 'datetime', 'closed_at' => 'datetime', 'count_detail' => 'array', 'summary' => 'array'];
    }

    public function register()
    {
        return $this->belongsTo(CashRegister::class, 'register_id');
    }
}
