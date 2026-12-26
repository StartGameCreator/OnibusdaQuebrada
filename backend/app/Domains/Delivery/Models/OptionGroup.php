<?php

namespace App\Domains\Delivery\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OptionGroup extends Model
{
    protected $table = 'dl_option_groups';

    protected $fillable = ['product_id', 'name', 'kind', 'min', 'max', 'pricing', 'position'];

    protected function casts(): array
    {
        return ['min' => 'integer', 'max' => 'integer'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function options(): HasMany
    {
        return $this->hasMany(Option::class, 'group_id')->orderBy('position')->orderBy('id');
    }
}
