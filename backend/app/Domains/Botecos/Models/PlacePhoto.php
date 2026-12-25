<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlacePhoto extends Model
{
    protected $table = 'bt_place_photos';

    protected $fillable = ['place_id', 'kind', 'path', 'widths', 'placeholder', 'caption', 'hidden', 'position'];

    protected function casts(): array
    {
        return ['widths' => 'array', 'hidden' => 'boolean'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
