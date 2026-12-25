<?php

namespace App\Domains\Botecos\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Inscrição de um estabelecimento com um prato (ADR-100). */
class Entry extends Model
{
    protected $table = 'bt_entries';

    protected $fillable = ['code', 'edition_id', 'place_id', 'edition_category_id', 'dish_name', 'dish_description', 'dish_price_cents', 'dish_photo_path', 'status', 'review_note', 'rules_accepted_at', 'approved_at', 'final_position', 'final_category_position', 'final_city_position', 'final_score'];

    protected function casts(): array
    {
        return ['rules_accepted_at' => 'datetime', 'approved_at' => 'datetime'];
    }

    public function edition(): BelongsTo
    {
        return $this->belongsTo(Edition::class);
    }

    public function place(): BelongsTo
    {
        return $this->belongsTo(Place::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(EditionCategory::class, 'edition_category_id');
    }

    public function visits(): HasMany
    {
        return $this->hasMany(Visit::class);
    }

    public function evaluations(): HasMany
    {
        return $this->hasMany(Evaluation::class);
    }

    public function awards(): HasMany
    {
        return $this->hasMany(Award::class);
    }
}
