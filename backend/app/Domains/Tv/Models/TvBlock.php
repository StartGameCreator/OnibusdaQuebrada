<?php

namespace App\Domains\Tv\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Bloco da página inicial (destaque, ao vivo, fileira de canal…). */
class TvBlock extends Model
{
    protected $table = 'tv_blocks';

    protected $fillable = ['type', 'title', 'category_id', 'items', 'position', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'items' => 'integer'];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TvCategory::class);
    }
}
