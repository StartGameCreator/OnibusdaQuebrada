<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectModule extends Model
{
    protected $table = 'mc_project_modules';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'parent_module_id', 'template_id', 'label', 'x_mm', 'y_mm', 'z_mm', 'width_mm', 'height_mm', 'depth_mm', 'params'];

    protected function casts(): array
    {
        return ['params' => 'array'];
    }
}
