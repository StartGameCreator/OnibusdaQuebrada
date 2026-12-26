<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;

class CommissionRule extends Model
{
    protected $table = 'dl_commission_rules';

    protected $fillable = ['scope', 'scope_id', 'name', 'percent_bp', 'fixed_cents', 'promo', 'starts_at', 'ends_at', 'active'];

    protected function casts(): array
    {
        return ['promo' => 'boolean', 'active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'percent_bp' => 'integer', 'fixed_cents' => 'integer'];
    }
}
