<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Modelo de contrato editável, sujeito à revisão jurídica. */
class ContractTemplate extends Model
{
    protected $table = 'mc_contract_templates';

    protected $fillable = ['workshop_id', 'kind', 'name', 'body', 'version', 'legal_review', 'reviewed_by', 'reviewed_at', 'active'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime', 'active' => 'boolean'];
    }
}
