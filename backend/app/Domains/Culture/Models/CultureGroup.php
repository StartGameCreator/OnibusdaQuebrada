<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureGroup extends Model
{
    protected $fillable = ['slug', 'name', 'description', 'rules', 'tags', 'visibility', 'owner_id', 'avatar_media_id', 'members_count', 'posts_count', 'status'];

    protected function casts(): array
    {
        return ['tags' => 'array'];
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(CultureMedia::class, 'avatar_media_id');
    }

    public function card(?string $myStatus = null, ?string $myRole = null): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'url_path' => "/grupos/{$this->slug}", 'name' => $this->name, 'description' => $this->description,
            'tags' => collect($this->tags ?? [])->map(fn ($t) => ['key' => $t, 'label' => CultureCatalog::TAGS[$t] ?? $t])->values(),
            'visibility' => $this->visibility, 'members_count' => $this->members_count, 'posts_count' => $this->posts_count,
            'avatar' => $this->avatar?->status === 'ready' ? $this->avatar->toApiArray() : null, 'status' => $this->status,
            'my_status' => $myStatus, 'my_role' => $myRole,
        ];
    }
}
