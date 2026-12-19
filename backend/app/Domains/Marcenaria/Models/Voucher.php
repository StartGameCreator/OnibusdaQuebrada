<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Vale-compra da marcenaria (código impresso; saldo usado em uma ou mais compras). ADR-075. */
class Voucher extends Model
{
    protected $table = 'mc_vouchers';

    protected $fillable = ['workshop_id', 'code', 'initial_cents', 'balance_cents', 'customer_id', 'expires_on', 'status', 'origin_sale_id', 'created_by'];

    protected function casts(): array
    {
        return ['expires_on' => 'date'];
    }
}
