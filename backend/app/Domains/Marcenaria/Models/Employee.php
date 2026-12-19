<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Colaborador (próprio ou terceirizado); `user_id` liga ao acesso do painel. */
class Employee extends Model
{
    protected $table = 'mc_employees';

    protected $fillable = ['workshop_id', 'user_id', 'code', 'name', 'kind', 'job_role', 'document', 'document_masked', 'phone', 'email', 'hired_on', 'terminated_on', 'status', 'hourly_cost_cents', 'payroll_ref', 'notes'];

    protected $hidden = ['document', 'phone'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'CL-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['document' => 'encrypted', 'phone' => 'encrypted', 'hired_on' => 'date', 'terminated_on' => 'date'];
    }
}
