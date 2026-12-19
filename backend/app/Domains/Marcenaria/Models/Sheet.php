<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Chapa individual (seção 17): identificação, medidas reais, lote, custo, depósito e situação. Reserva exclusiva por projeto. */
class Sheet extends Model
{
    protected $table = 'mc_sheets';

    protected $fillable = ['workshop_id', 'code', 'material_id', 'manufacturer', 'color', 'thickness_mm', 'length_mm', 'width_mm', 'grain', 'lot', 'cost_cents', 'consumed_cost_cents', 'warehouse_id', 'location',
        'status', 'reserved_project_id', 'reserved_by', 'reserved_at', 'cutting_sheet_id', 'receipt_id', 'notes'];

    /** Código individual impresso na etiqueta (CH-000001), gerado ao criar. */
    protected static function booted(): void
    {
        static::created(function (self $m) {
            if (! $m->code) {
                $m->code = 'CH-'.str_pad((string) $m->id, 6, '0', STR_PAD_LEFT);
                $m->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return ['reserved_at' => 'datetime'];
    }

    public function material()
    {
        return $this->belongsTo(Material::class);
    }
}
