<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Lançamento do crédito interno do cliente (entrada por devolução/ajuste, saída por uso). Saldo = soma. Imutável. ADR-075. */
class CustomerCredit extends Model
{
    protected $table = 'mc_customer_credits';

    public const UPDATED_AT = null;

    protected $fillable = ['workshop_id', 'customer_id', 'amount_cents', 'kind', 'pos_sale_id', 'note', 'user_id', 'created_at'];

    protected function casts(): array
    {
        return ['created_at' => 'datetime'];
    }
}
