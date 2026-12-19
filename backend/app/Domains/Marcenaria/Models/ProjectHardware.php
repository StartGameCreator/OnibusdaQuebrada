<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class ProjectHardware extends Model
{
    protected $table = 'mc_project_hardware';

    public $timestamps = false;

    protected $fillable = ['project_version_id', 'hardware_id', 'component_id', 'quantity', 'rule_ref', 'unit_price_cents', 'total_cents'];
}
