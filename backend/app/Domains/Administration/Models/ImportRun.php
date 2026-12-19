<?php

namespace App\Domains\Administration\Models;

use Illuminate\Database\Eloquent\Model;

class ImportRun extends Model
{
    protected $fillable = ['type', 'source', 'company_id', 'file_path', 'status', 'stats', 'warnings', 'error', 'created_by', 'started_at', 'finished_at'];

    protected $hidden = ['file_path'];

    protected function casts(): array
    {
        return ['stats' => 'array', 'warnings' => 'array', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }
}
