<?php

namespace App\Domains\Pros\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Experiência da vida profissional (emprego, autônomo, empresa, formação…). */
class ProExperience extends Model
{
    protected $fillable = ['pro_profile_id', 'kind', 'title', 'organization', 'municipality_id', 'start_year', 'start_month', 'end_year', 'end_month', 'current', 'description'];

    protected function casts(): array
    {
        return ['current' => 'boolean'];
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'kind' => $this->kind, 'kind_label' => ProCatalog::EXPERIENCE_KINDS[$this->kind] ?? $this->kind,
            'title' => $this->title, 'organization' => $this->organization,
            'municipality_id' => $this->municipality_id, 'municipality' => $this->municipality ? "{$this->municipality->name} - {$this->municipality->uf}" : null,
            'start_year' => $this->start_year, 'start_month' => $this->start_month, 'end_year' => $this->end_year, 'end_month' => $this->end_month,
            'current' => $this->current, 'description' => $this->description,
        ];
    }
}
