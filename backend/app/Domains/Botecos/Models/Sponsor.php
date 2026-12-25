<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Sponsor extends Model
{
    protected $table = 'bt_sponsors';

    protected $fillable = ['edition_id', 'name', 'tier', 'url', 'logo_path', 'notes', 'starts_on', 'ends_on', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'starts_on' => 'date:Y-m-d', 'ends_on' => 'date:Y-m-d'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }
}
