<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Commission extends Model
{
    protected $table = 'mc_commissions';

    protected $fillable = ['payment_id', 'order_id', 'workshop_id', 'rate_bp', 'amount_cents', 'status'];
}
