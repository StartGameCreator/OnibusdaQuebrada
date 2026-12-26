<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Serviço oferecido pela oficina. */
class Service extends Model
{
    protected $table = 'me_services';

    protected $fillable = ['workshop_id', 'category_id', 'name', 'description', 'photo_path', 'price_from_cents', 'needs_assessment', 'estimated_time', 'bookable', 'duration_min', 'needs', 'active', 'hidden', 'position'];

    protected function casts(): array
    {
        return ['needs_assessment' => 'boolean', 'bookable' => 'boolean', 'active' => 'boolean', 'hidden' => 'boolean', 'needs' => 'array', 'duration_min' => 'integer', 'price_from_cents' => 'integer'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
