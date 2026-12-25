<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Visit extends Model
{
    protected $table = 'bt_visits';

    protected $fillable = ['edition_id', 'entry_id', 'juror_id', 'scheduled_for', 'status'];

    protected function casts(): array
    {
        return ['scheduled_for' => 'date:Y-m-d'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(Entry::class);
    }

    public function juror(): BelongsTo
    {
        return $this->belongsTo(Juror::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }
}
