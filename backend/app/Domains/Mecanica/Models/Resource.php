<?php

namespace App\Domains\Mecanica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Recurso da agenda: mecânico, elevador, box ou equipamento. */
class Resource extends Model
{
    protected $table = 'me_resources';

    protected $fillable = ['workshop_id', 'kind', 'name', 'active'];

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    public function workshop(): BelongsTo
    {
        return $this->belongsTo(Workshop::class);
    }
}
