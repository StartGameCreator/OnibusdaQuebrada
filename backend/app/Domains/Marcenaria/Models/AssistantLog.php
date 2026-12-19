<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Pergunta ao assistente do ERP (auditoria). */
class AssistantLog extends Model
{
    protected $table = 'mc_assistant_logs';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'user_id', 'question', 'mode', 'tool', 'args', 'status', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['args' => 'array', 'created_at' => 'datetime'];
    }
}
