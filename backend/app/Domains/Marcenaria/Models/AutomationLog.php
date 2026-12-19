<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Registro de aviso automático já disparado (não repetir). */
class AutomationLog extends Model
{
    protected $table = 'mc_automation_logs';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'key', 'ref_type', 'ref_id', 'period', 'recipients', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
