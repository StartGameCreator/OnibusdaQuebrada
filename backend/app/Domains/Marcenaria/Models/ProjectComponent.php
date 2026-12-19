<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectComponent extends Model
{
    protected $table = 'mc_project_components';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'module_id', 'code', 'name', 'role', 'length_mm', 'width_mm', 'thickness_mm', 'material_id', 'color_id', 'grain',
        'edge_banding', 'quantity', 'placement', 'drilling'];

    protected function casts(): array
    {
        return ['edge_banding' => 'array', 'placement' => 'array', 'drilling' => 'array'];
    }
}
