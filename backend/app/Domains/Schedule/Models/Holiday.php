<?php

namespace App\Domains\Schedule\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    protected $fillable = ['date', 'name', 'scope', 'state_id', 'municipality_id', 'source'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }
}
