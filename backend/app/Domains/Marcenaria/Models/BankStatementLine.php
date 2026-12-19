<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Linha do extrato para conciliar. */
class BankStatementLine extends Model
{
    protected $table = 'mc_bank_statement_lines';

    protected $fillable = ['statement_id', 'account_id', 'fitid', 'posted_on', 'amount_cents', 'fee_cents', 'description', 'reference', 'status', 'movement_id', 'transaction_id'];

    protected function casts(): array
    {
        return ['posted_on' => 'date'];
    }
}
