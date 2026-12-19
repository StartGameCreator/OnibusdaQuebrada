<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class AssemblyStep extends Model
{
    protected $table = 'mc_assembly_steps';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'number', 'title', 'description', 'component_ids', 'hardware', 'tools', 'depends_on', 'illustration'];

    protected function casts(): array
    {
        return ['component_ids' => 'array', 'hardware' => 'array', 'tools' => 'array', 'depends_on' => 'array', 'illustration' => 'array'];
    }
}
