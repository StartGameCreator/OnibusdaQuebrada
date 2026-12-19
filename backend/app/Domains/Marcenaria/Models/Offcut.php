<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Retalho reaproveitável (sobra de plano finalizado ou cadastro manual). */
class Offcut extends Model
{
    protected $table = 'mc_material_offcuts';

    protected $fillable = ['workshop_id', 'material_id', 'color_id', 'length_mm', 'width_mm', 'thickness_mm', 'source_plan_id', 'status', 'location',
        'code', 'grain', 'warehouse_id', 'cost_cents', 'condition', 'source_project_id', 'source_sheet_id', 'used_plan_id', 'marketplace_listed', 'price_cents', 'discarded_at', 'discard_reason'];

    /** Código individual impresso na etiqueta (SB-000001), gerado ao criar. */
    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'SB-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['marketplace_listed' => 'boolean', 'discarded_at' => 'datetime'];
    }

    public function material(): BelongsTo
    {
        return $this->belongsTo(Material::class, 'material_id');
    }
}
