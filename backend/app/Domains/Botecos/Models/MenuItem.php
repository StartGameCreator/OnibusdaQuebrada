<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MenuItem extends Model
{
    protected $table = 'bt_menu_items';

    protected $fillable = ['place_id', 'section', 'name', 'description', 'price_cents', 'photo_path', 'active', 'position'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }
}
