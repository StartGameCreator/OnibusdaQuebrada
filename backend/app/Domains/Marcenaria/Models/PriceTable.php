<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Tabela de preço do PDV (varejo, atacado, parceiros…). ADR-074. */
class PriceTable extends Model
{
    protected $table = 'mc_price_tables';

    protected $fillable = ['workshop_id', 'name', 'kind', 'is_default', 'active', 'valid_from', 'valid_until'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean', 'active' => 'boolean', 'valid_from' => 'date', 'valid_until' => 'date'];
    }
}
