<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ChargeRule extends Model
{
    protected $table = 'mc_charge_rules';

    protected $fillable = ['feature', 'enabled', 'payer', 'price_cents', 'free_quota_month', 'notes', 'updated_by_user_id'];

    protected function casts(): array
    {
        return ['enabled' => 'boolean'];
    }
}
