<?php

namespace App\Domains\News\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use App\Domains\News\Services\VideoEmbed;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class NewsArticle extends Model
{
    use SoftDeletes;

    public const STATUSES = ['draft', 'review', 'scheduled', 'published', 'archived'];

    /** Portais que usam a mesma redação (ADR-057). */
    public const PORTALS = ['noticias', 'politica'];

    /** Pasta (disco public) das capas convertidas para a prévia de compartilhamento (JPEG 1200×630). */
    public const OG_COVER_FOLDER = 'news/og';

    public const SCOPES = ['municipal' => 'Municipal', 'estadual' => 'Estadual', 'nacional' => 'Nacional'];

    protected $fillable = [
        'slug', 'portal', 'state_uf', 'geo_scope', 'title', 'subtitle', 'body', 'news_category_id', 'municipality_id', 'author_id', 'byline', 'editor_id',
        'status', 'format', 'video_provider', 'video_ref', 'video_is_live', 'carousel_order', 'published_at', 'cover_path', 'cover_caption', 'cover_credit', 'is_featured', 'is_breaking', 'is_sponsored', 'ai_assisted',
        'source_name', 'source_url', 'tags', 'correction_note', 'corrected_at', 'review_note',
    ];

    protected function casts(): array
    {
        return [
            'published_at' => 'datetime', 'corrected_at' => 'datetime', 'tags' => 'array',
            'is_featured' => 'boolean', 'is_breaking' => 'boolean', 'is_sponsored' => 'boolean', 'video_is_live' => 'boolean', 'ai_assisted' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(NewsCategory::class, 'news_category_id');
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }

    public function scopePortal(Builder $q, string $portal): Builder
    {
        return $q->where('news_articles.portal', $portal);
    }

    /** Só o que o público pode ver: publicado e com data já alcançada. */
    public function scopePublic(Builder $q): Builder
    {
        return $q->where('status', 'published')->where('published_at', '<=', now());
    }

    public function isPublic(): bool
    {
        return $this->status === 'published' && $this->published_at !== null && $this->published_at->lte(now());
    }

    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::limit(Str::slug($title), 120, '') ?: 'materia';
        $slug = $base;
        $i = 2;
        while (self::withTrashed()->where('slug', $slug)->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))->exists()) {
            $slug = $base.'-'.$i++;
        }

        return $slug;
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? Storage::disk('public')->url($this->cover_path) : null;
    }

    /** Capa enviada ou, em vídeo do YouTube, a miniatura do próprio vídeo. */
    public function displayImageUrl(): ?string
    {
        return $this->coverUrl() ?? ($this->video_provider && $this->video_ref ? VideoEmbed::thumbnailUrl($this->video_provider, $this->video_ref) : null);
    }

    public function videoArray(): ?array
    {
        return $this->video_provider && $this->video_ref ? VideoEmbed::toArray($this->video_provider, $this->video_ref, (bool) $this->video_is_live) : null;
    }

    public function readingMinutes(): int
    {
        return max(1, (int) ceil(str_word_count(strip_tags($this->body)) / 200));
    }

    /** Cartão (listas). Nunca expõe e-mail nem id do autor. */
    public function toCardArray(): array
    {
        return [
            'slug' => $this->slug,
            'title' => $this->title,
            'subtitle' => $this->subtitle,
            'category' => $this->category ? ['slug' => $this->category->slug, 'name' => $this->category->name, 'color' => $this->category->color] : null,
            'municipality' => $this->municipality?->name,
            'municipality_id' => $this->municipality_id,
            'uf' => $this->state_uf,
            'geo_scope' => $this->geo_scope,
            'format' => $this->format ?? 'article',
            'cover_url' => $this->displayImageUrl(),
            'cover_caption' => $this->cover_caption,
            'video' => $this->videoArray(),
            'is_breaking' => $this->is_breaking,
            'is_sponsored' => $this->is_sponsored,
            'published_at' => $this->published_at?->toIso8601ZuluString(),
            'reading_minutes' => $this->readingMinutes(),
        ];
    }

    public function toPublicArray(): array
    {
        return [
            ...$this->toCardArray(),
            'body' => $this->body,
            'byline' => $this->byline ?: ($this->author?->name ?? 'Redação'),
            'ai_assisted' => $this->ai_assisted,
            'cover_credit' => $this->cover_credit,
            'source' => $this->source_name ? ['name' => $this->source_name, 'url' => $this->source_url] : null,
            'tags' => $this->tags ?? [],
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
            'correction' => $this->correction_note ? ['note' => $this->correction_note, 'at' => $this->corrected_at?->toIso8601ZuluString()] : null,
        ];
    }
}
