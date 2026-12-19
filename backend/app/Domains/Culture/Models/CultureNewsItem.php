<?php

namespace App\Domains\Culture\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureNewsItem extends Model
{
    protected $fillable = ['culture_news_source_id', 'guid_hash', 'title', 'summary', 'url', 'categories', 'published_at', 'status', 'hidden_reason', 'hidden_by', 'clicks'];

    protected function casts(): array
    {
        return ['categories' => 'array', 'published_at' => 'datetime'];
    }

    public function scopeVisible($q)
    {
        return $q->where('status', 'visible')->whereHas('source', fn ($s) => $s->where('is_active', true));
    }

    public function source(): BelongsTo
    {
        return $this->belongsTo(CultureNewsSource::class, 'culture_news_source_id');
    }

    public function card(): array
    {
        return ['id' => $this->id, 'title' => $this->title, 'summary' => $this->summary, 'url' => $this->url, 'categories' => $this->categories ?? [],
            'published_at' => $this->published_at?->toIso8601String(), 'source' => $this->source?->publicCard()];
    }
}
