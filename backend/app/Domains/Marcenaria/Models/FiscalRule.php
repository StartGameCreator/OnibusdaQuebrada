<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Regra fiscal versionada, parametrizada e aprovada pelo contador (nada fixo no código). */
class FiscalRule extends Model
{
    protected $table = 'mc_fiscal_rules';

    protected $fillable = ['workshop_id', 'name', 'operation', 'document_model', 'cfop', 'icms_cst', 'icms_csosn', 'taxes', 'service_code', 'version', 'valid_from', 'valid_until', 'approved_by', 'active'];

    protected function casts(): array
    {
        return ['taxes' => 'array', 'valid_from' => 'date', 'valid_until' => 'date', 'active' => 'boolean'];
    }
}
