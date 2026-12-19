<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Inspeção registrada (imutável). */
class QualityInspection extends Model
{
    protected $table = 'mc_quality_inspections';

    public $timestamps = false;

    protected $fillable = ['workshop_id', 'production_order_id', 'operation_id', 'piece_id', 'kind', 'results', 'passed', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['results' => 'array', 'passed' => 'boolean', 'created_at' => 'datetime'];
    }
}
