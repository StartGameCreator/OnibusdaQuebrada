<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Conta a receber ou a pagar da marcenaria. */
class FinancialTransaction extends Model
{
    protected $table = 'mc_financial_transactions';

    protected $fillable = ['workshop_id', 'kind', 'category', 'description', 'amount_cents', 'due_on', 'paid_on', 'status', 'counterparty', 'order_id', 'payment_id', 'created_by_user_id', 'pos_sale_id', 'installment_number',
        'chart_account_id', 'cost_center_id', 'account_id', 'project_id', 'recurrence_id', 'renegotiation_id', 'competence_on', 'paid_principal_cents', 'document', 'notes', 'reversed_at', 'reversal_reason'];

    protected function casts(): array
    {
        return ['due_on' => 'date', 'paid_on' => 'date', 'competence_on' => 'date', 'reversed_at' => 'datetime'];
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'kind' => $this->kind, 'category' => $this->category, 'description' => $this->description, 'amount_cents' => (int) $this->amount_cents,
            'due_on' => $this->due_on?->toDateString(), 'paid_on' => $this->paid_on?->toDateString(), 'status' => $this->status, 'counterparty' => $this->counterparty,
            'order_id' => $this->order_id, 'overdue' => $this->status === 'open' && $this->due_on?->lt(today())];
    }
}
