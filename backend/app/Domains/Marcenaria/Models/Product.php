<?php

namespace App\Domains\Marcenaria\Models;

use Illuminate\Database\Eloquent\Model;

/** Produto, insumo ou serviço vendável (camada de venda; chapa/ferragem aponta para o cadastro técnico). ADR-074. */
class Product extends Model
{
    protected $table = 'mc_products';

    protected $fillable = ['workshop_id', 'sku', 'barcode', 'plu', 'kind', 'name', 'description', 'category', 'subcategory', 'brand', 'manufacturer', 'vendor_name', 'unit', 'material_id', 'hardware_id',
        'length_mm', 'width_mm', 'thickness_mm', 'weight_g', 'color', 'texture', 'cost_cents', 'avg_cost_cents', 'price_cents', 'price_m2_cents', 'min_stock', 'max_stock', 'location',
        'fiscal', 'photo_media_id', 'track_stock', 'weighable', 'pos_visible', 'active'];

    protected function casts(): array
    {
        return ['fiscal' => 'array', 'track_stock' => 'boolean', 'weighable' => 'boolean', 'pos_visible' => 'boolean', 'active' => 'boolean', 'min_stock' => 'float', 'max_stock' => 'float'];
    }

    public function material()
    {
        return $this->belongsTo(Material::class);
    }

    public function prices()
    {
        return $this->hasMany(ProductPrice::class);
    }
}
