<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Option extends Model
{
    protected $table = 'dl_options';

    protected $fillable = ['group_id', 'name', 'price_cents', 'max_qty', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'price_cents' => 'integer', 'max_qty' => 'integer'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(OptionGroup::class, 'group_id');
    }
}
