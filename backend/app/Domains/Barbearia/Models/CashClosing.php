<?php

namespace App\Domains\Barbearia\Models;

use Illuminate\Database\Eloquent\Model;

class CashClosing extends Model
{
    protected $table = 'bb_cash_closings';

    protected $fillable = ['shop_id', 'day', 'totals', 'expected_cash_cents', 'counted_cash_cents', 'difference_cents', 'notes', 'closed_by'];

    protected function casts(): array
    {
        return ['totals' => 'array', 'day' => 'date:Y-m-d'];
    }
}
