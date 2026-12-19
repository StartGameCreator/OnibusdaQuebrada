<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Peça rastreável de uma ordem de produção (seção 24): código único PC-0000001 e QR. */
class ProductionPiece extends Model
{
    protected $table = 'mc_production_pieces';

    protected $fillable = ['workshop_id', 'production_order_id', 'cutting_piece_id', 'uid', 'component_code', 'name', 'length_mm', 'width_mm', 'thickness_mm', 'material_id', 'sheet_id', 'plan_sheet_index', 'last_step', 'status'];

    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->uid) {
                $m->uid = 'PC-'.str_pad((string) $m->id, 7, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    public function sheet(): BelongsTo
    {
        return $this->belongsTo(Sheet::class);
    }

    protected function casts(): array
    {
        return [];
    }
}
