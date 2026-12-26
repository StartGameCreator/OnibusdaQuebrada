<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subscription extends Model
{
    protected $table = 'dl_subscriptions';

    protected $fillable = ['store_id', 'plan_id', 'monthly_cents', 'starts_on', 'ends_on', 'note', 'created_by'];

    protected function casts(): array
    {
        return ['monthly_cents' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }
}
