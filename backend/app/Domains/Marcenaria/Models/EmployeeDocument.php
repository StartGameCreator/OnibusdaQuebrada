<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Documento do colaborador (disco privado). */
class EmployeeDocument extends Model
{
    protected $table = 'mc_employee_documents';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'employee_id', 'kind', 'name', 'disk', 'path', 'mime', 'bytes', 'expires_on', 'uploaded_by', 'created_at'];

    protected function casts(): array
    {
        return ['expires_on' => 'date', 'created_at' => 'datetime'];
    }
}
