<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StoreCourier extends Model
{
    protected $table = 'dl_store_couriers';

    protected $fillable = ['store_id', 'courier_id', 'status', 'pay_cents'];

    protected function casts(): array
    {
        return ['pay_cents' => 'integer'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function courier(): BelongsTo
    {
        return $this->belongsTo(Courier::class);
    }
}
