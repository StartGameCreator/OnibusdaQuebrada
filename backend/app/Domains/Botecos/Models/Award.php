<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Award extends Model
{
    protected $table = 'bt_awards';

    protected $fillable = ['code', 'edition_id', 'entry_id', 'prize_id', 'title', 'automatic', 'status', 'delivered_at', 'delivery_note'];

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'delivered_at' => 'datetime'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function prize(): BelongsTo
    {
        return $this->belongsTo(Prize::class);
    }
}
