<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Regra construtiva personalizada da marcenaria (chave de Engine\Rules::DEFAULTS em params.value). */
class ParametricRule extends Model
{
    protected $table = 'mc_parametric_rules';

    protected $fillable = ['template_id', 'workshop_id', 'key', 'name', 'params', 'version'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }
}
