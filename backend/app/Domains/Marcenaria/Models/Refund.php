<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class Refund extends Model
{
    protected $table = 'mc_refunds';

    protected $fillable = ['payment_id', 'provider_refund_id', 'amount_cents', 'reason', 'status', 'requested_by_user_id'];
}
