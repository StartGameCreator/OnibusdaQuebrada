<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformCharge extends Model
{
    protected $table = 'mc_platform_charges';

    protected $fillable = ['reference', 'kind', 'owner_type', 'owner_id', 'plan_id', 'periods', 'amount_cents', 'status', 'preference_id', 'provider_payment_id', 'provider_data',
        'approved_at', 'created_by_user_id'];

    protected function casts(): array
    {
        return ['provider_data' => 'array', 'approved_at' => 'datetime'];
    }
}
