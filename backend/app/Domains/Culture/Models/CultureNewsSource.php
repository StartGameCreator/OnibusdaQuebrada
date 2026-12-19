<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use App\Domains\Geolocation\Models\Municipality;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CultureNewsSource extends Model
{
    public const SCOPES = ['federal' => 'Federal', 'estadual' => 'Estadual', 'municipal' => 'Municipal', 'outro' => 'Outro órgão público'];

    protected $fillable = ['name', 'feed_url', 'feed_hash', 'site_url', 'scope', 'uf', 'municipality_id', 'segment', 'include_keywords', 'exclude_keywords', 'fetch_every_minutes',
        'is_active', 'status', 'last_error', 'consecutive_failures', 'last_fetched_at', 'last_success_at', 'next_fetch_at', 'etag', 'last_modified', 'items_count', 'created_by'];

    protected function casts(): array
    {
        return ['include_keywords' => 'array', 'exclude_keywords' => 'array', 'is_active' => 'boolean', 'last_fetched_at' => 'datetime', 'last_success_at' => 'datetime', 'next_fetch_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CultureNewsItem::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    /** Dados públicos da fonte (sem estado interno de coleta). */
    public function publicCard(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'site_url' => $this->site_url, 'scope' => $this->scope, 'scope_label' => self::SCOPES[$this->scope] ?? $this->scope,
            'uf' => $this->uf, 'municipality' => $this->municipality?->name, 'segment' => $this->segment, 'segment_label' => $this->segment ? (CultureCatalog::SEGMENTS[$this->segment] ?? null) : null];
    }

    public function adminArray(): array
    {
        return [...$this->publicCard(), ...$this->only(['feed_url', 'municipality_id', 'include_keywords', 'exclude_keywords', 'fetch_every_minutes', 'is_active', 'status', 'last_error', 'consecutive_failures', 'items_count']),
            'last_fetched_at' => $this->last_fetched_at?->toIso8601String(), 'last_success_at' => $this->last_success_at?->toIso8601String(), 'next_fetch_at' => $this->next_fetch_at?->toIso8601String()];
    }
}
