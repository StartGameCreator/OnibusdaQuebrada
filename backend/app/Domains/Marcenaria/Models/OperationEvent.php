<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Evento imutável de uma operação (início, pausa, retomada, conclusão). */
class OperationEvent extends Model
{
    protected $table = 'mc_operation_events';

    public $timestamps = false;

    protected $fillable = ['operation_id', 'kind', 'user_id', 'note', 'at'];

    protected function casts(): array
    {
        return ['at' => 'datetime'];
    }
}
