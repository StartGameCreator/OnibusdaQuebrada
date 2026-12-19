<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuttingPlan extends Model
{
    protected $table = 'mc_cutting_plans';

    protected $fillable = ['workshop_id', 'project_version_id', 'algorithm', 'kerf_mm', 'trim_mm', 'settings', 'sheets_count', 'used_area_mm2', 'waste_area_mm2', 'utilization',
        'summary', 'status', 'finalized_at', 'finalized_by_user_id'];

    protected function casts(): array
    {
        return ['settings' => 'array', 'summary' => 'array', 'utilization' => 'float', 'finalized_at' => 'datetime'];
    }

    public function sheets(): HasMany
    {
        return $this->hasMany(CuttingSheet::class, 'cutting_plan_id')->orderBy('index');
    }

    public function version(): BelongsTo
    {
        return $this->belongsTo(ProjectVersion::class, 'project_version_id');
    }
}
