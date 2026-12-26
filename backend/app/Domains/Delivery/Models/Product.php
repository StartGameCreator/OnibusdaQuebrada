<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Product extends Model
{
    use SoftDeletes;

    protected $table = 'dl_products';

    protected $fillable = ['store_id', 'section_id', 'kind', 'name', 'description', 'sku', 'price_cents', 'promo_cents', 'promo_until', 'prep_min', 'max_qty', 'allow_note', 'adults_only', 'track_stock', 'stock', 'photo_path', 'active', 'sold_out', 'hidden', 'sold_count', 'position'];

    protected function casts(): array
    {
        return ['price_cents' => 'integer', 'promo_cents' => 'integer', 'promo_until' => 'datetime', 'max_qty' => 'integer', 'prep_min' => 'integer', 'allow_note' => 'boolean', 'adults_only' => 'boolean', 'track_stock' => 'boolean', 'stock' => 'integer',
            'active' => 'boolean', 'sold_out' => 'boolean', 'hidden' => 'boolean', 'sold_count' => 'integer'];
    }

    /** O que aparece no cardápio público (esgotado aparece, mas não vende). */
    public function scopeListed(Builder $q): Builder
    {
        return $q->where('dl_products.active', true)->where('dl_products.hidden', false);
    }

    public function available(): bool
    {
        return $this->active && ! $this->hidden && ! $this->sold_out && (! $this->track_stock || $this->stock > 0);
    }

    /** Preço promocional só enquanto vale; null = preço normal. */
    public function promo(): ?int
    {
        return $this->promo_cents !== null && $this->promo_cents < $this->price_cents && ($this->promo_until === null || $this->promo_until->isFuture()) ? $this->promo_cents : null;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(OptionGroup::class)->orderBy('position')->orderBy('id');
    }
}
