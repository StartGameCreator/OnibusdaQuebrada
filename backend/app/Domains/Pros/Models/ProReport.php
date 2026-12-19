<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;

class ProReport extends Model
{
    protected $fillable = ['reporter_id', 'target_type', 'target_id', 'reason', 'details', 'snapshot', 'status', 'resolved_by', 'resolution'];

    protected function casts(): array
    {
        return ['snapshot' => 'array'];
    }
}
