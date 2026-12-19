<?php

namespace App\Domains\Culture\Models;

use Illuminate\Database\Eloquent\Model;

class CultureReport extends Model
{
    protected $fillable = ['user_id', 'target_type', 'target_id', 'reason', 'details', 'snapshot', 'status'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
