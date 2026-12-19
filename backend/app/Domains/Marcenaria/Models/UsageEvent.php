<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class UsageEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'mc_usage_events';

    protected $fillable = ['feature', 'workshop_id', 'user_id', 'project_id', 'payer', 'mode', 'amount_cents', 'status', 'order_id', 'period'];
}
