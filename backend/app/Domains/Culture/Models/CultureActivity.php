<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\ResumeCatalog;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureActivity extends Model
{
    protected $fillable = ['culture_profile_id', 'kind', 'title', 'organization', 'role', 'place', 'municipality_id', 'start_year', 'start_month', 'end_year', 'end_month', 'current', 'description', 'url', 'sort'];

    protected function casts(): array
    {
        return ['current' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function toApiArray(): array
    {
        return [
            ...$this->only(['id', 'kind', 'title', 'organization', 'role', 'place', 'municipality_id', 'start_year', 'start_month', 'end_year', 'end_month', 'current', 'description', 'url', 'sort']),
            'kind_label' => ResumeCatalog::ACTIVITY_KINDS[$this->kind] ?? $this->kind,
            'municipality' => $this->municipality ? ['name' => $this->municipality->name, 'uf' => $this->municipality->uf] : null,
        ];
    }
}
