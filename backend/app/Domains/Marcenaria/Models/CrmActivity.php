<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Atividade do CRM (nota, ligação, WhatsApp, visita, e-mail, tarefa). */
class CrmActivity extends Model
{
    protected $table = 'mc_crm_activities';

    protected $fillable = ['workshop_id', 'deal_id', 'customer_id', 'kind', 'body', 'due_at', 'done_at', 'user_id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }
}
