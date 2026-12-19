<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chapa, fita ou outro material (catálogo central com workshop_id nulo, ou próprio da marcenaria). */
class Material extends Model
{
    protected $table = 'mc_materials';

    protected $fillable = ['workshop_id', 'sku', 'manufacturer', 'name', 'category', 'color_id', 'texture', 'photo_media_id', 'thickness_mm', 'sheet_length_mm', 'sheet_width_mm',
        'weight_kg_m2', 'grain', 'sale_unit', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'weight_kg_m2' => 'float'];
    }

    public function prices(): HasMany
    {
        return $this->hasMany(MaterialPrice::class, 'material_id');
    }

    public function toApiArray(?MaterialPrice $price = null): array
    {
        return ['id' => $this->id, 'own' => $this->workshop_id !== null, 'sku' => $this->sku, 'manufacturer' => $this->manufacturer, 'name' => $this->name, 'category' => $this->category,
            'thickness_mm' => $this->thickness_mm, 'sheet_length_mm' => $this->sheet_length_mm, 'sheet_width_mm' => $this->sheet_width_mm, 'grain' => $this->grain,
            'sale_unit' => $this->sale_unit, 'active' => $this->active,
            'price' => $price ? ['sheet_cents' => $price->price_sheet_cents, 'm2_cents' => $price->price_m2_cents, 'm_cents' => $price->price_m_cents, 'updated_at' => $price->price_updated_at?->toIso8601String()] : null];
    }
}
