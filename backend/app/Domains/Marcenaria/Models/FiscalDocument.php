<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Pré-nota fiscal (rascunho conferido); emissão só quando o módulo for ligado. */
class FiscalDocument extends Model
{
    protected $table = 'mc_fiscal_documents';

    protected $fillable = ['workshop_id', 'model', 'status', 'environment', 'rule_id', 'rule_version', 'pos_sale_id', 'order_id', 'total_cents', 'payload', 'issues', 'number', 'series', 'access_key', 'xml_path', 'created_by'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'issues' => 'array'];
    }
}
