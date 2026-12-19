<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CuttingSheet extends Model
{
    protected $table = 'mc_cutting_sheets';

    public $timestamps = false;

    protected $fillable = ['cutting_plan_id', 'material_id', 'color_id', 'offcut_id', 'index', 'length_mm', 'width_mm', 'used_area_mm2', 'waste_area_mm2', 'cut_sequence', 'leftovers'];

    protected function casts(): array
    {
        return ['cut_sequence' => 'array', 'leftovers' => 'array'];
    }

    public function pieces(): HasMany
    {
        return $this->hasMany(CuttingPiece::class, 'cutting_sheet_id');
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
