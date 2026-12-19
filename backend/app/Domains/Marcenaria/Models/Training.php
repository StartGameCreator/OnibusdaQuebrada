<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Treinamento com validade. */
class Training extends Model
{
    protected $table = 'mc_trainings';

    protected $fillable = ['workshop_id', 'employee_id', 'title', 'provider', 'completed_on', 'expires_on', 'hours', 'notes', 'created_by'];

    protected function casts(): array
    {
        return ['completed_on' => 'date', 'expires_on' => 'date'];
    }
}
