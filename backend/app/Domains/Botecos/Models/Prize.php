<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Prize extends Model
{
    protected $table = 'bt_prizes';

    protected $fillable = ['edition_id', 'edition_category_id', 'sponsor_id', 'place_position', 'per_city', 'kind', 'title', 'description', 'conditions', 'featured_days', 'position'];

    protected function casts(): array
    {
        return ['per_city' => 'boolean'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EditionCategory::class, 'edition_category_id');
    }

    public function sponsor(): BelongsTo
    {
        return $this->belongsTo(Sponsor::class);
    }
}
