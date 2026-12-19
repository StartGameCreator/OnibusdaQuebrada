<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectAssembly extends Model
{
    protected $table = 'mc_project_assemblies';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'component_a_id', 'component_b_id', 'joint', 'hardware_id', 'quantity', 'points'];

    protected function casts(): array
    {
        return ['points' => 'array'];
    }
}
