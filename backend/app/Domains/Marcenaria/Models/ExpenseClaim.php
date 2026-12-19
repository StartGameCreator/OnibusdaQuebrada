<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Despesa com pedido de reembolso (comprovante privado). */
class ExpenseClaim extends Model
{
    protected $table = 'mc_expense_claims';

    protected $fillable = ['workshop_id', 'employee_id', 'project_id', 'category', 'description', 'amount_cents', 'spent_on', 'receipt_disk', 'receipt_path', 'status', 'decided_by', 'decided_at', 'decision_note', 'transaction_id', 'created_by'];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'decided_at' => 'datetime'];
    }
}
