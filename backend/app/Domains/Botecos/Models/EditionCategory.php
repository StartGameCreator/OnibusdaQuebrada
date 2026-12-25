<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EditionCategory extends Model
{
    protected $table = 'bt_edition_categories';

    public $timestamps = false;

    protected $fillable = ['edition_id', 'name', 'position'];

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }
}
