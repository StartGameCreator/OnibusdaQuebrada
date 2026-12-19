<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Pagamento de venda de balcão. confirmation: operator (conferido pelo operador) | api (confirmado pela API do provedor). */
class PosPayment extends Model
{
    protected $table = 'mc_pos_payments';

    protected $fillable = ['workshop_id', 'sale_id', 'method', 'amount_cents', 'status', 'confirmation', 'installments', 'auth_code', 'provider', 'provider_ref', 'confirmed_at', 'confirmed_by', 'charge_id', 'voucher_id'];

    protected function casts(): array
    {
        return ['confirmed_at' => 'datetime'];
    }
}
