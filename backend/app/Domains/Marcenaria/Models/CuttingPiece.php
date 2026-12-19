<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

class CuttingPiece extends Model
{
    protected $table = 'mc_cutting_pieces';

    public $timestamps = false;

    protected $fillable = ['cutting_sheet_id', 'component_id', 'code', 'x_mm', 'y_mm', 'length_mm', 'width_mm', 'rotated', 'label_printed_at'];

    protected function casts(): array
    {
        return ['rotated' => 'boolean', 'label_printed_at' => 'datetime'];
    }
}
