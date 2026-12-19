<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Requisito do projeto com origem, confiança e validação (nada da IA vale sem confirmação). */
class ProjectRequirement extends Model
{
    protected $table = 'mc_project_requirements';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'key', 'value', 'unit', 'origin', 'confidence', 'validation', 'notes'];

    protected function casts(): array
    {
        return ['value' => 'json', 'confidence' => 'float'];
    }

    public function toApiArray(): array
    {
        return ['id' => $this->id, 'key' => $this->key, 'value' => $this->value, 'unit' => $this->unit, 'origin' => $this->origin, 'confidence' => $this->confidence,
            'validation' => $this->validation, 'notes' => $this->notes];
    }
}
