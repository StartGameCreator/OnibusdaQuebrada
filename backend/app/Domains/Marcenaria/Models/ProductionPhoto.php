<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Foto da produção em disco privado (só sai pelo painel autenticado). */
class ProductionPhoto extends Model
{
    protected $table = 'mc_production_photos';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'operation_id', 'nonconformity_id', 'path', 'bytes', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
