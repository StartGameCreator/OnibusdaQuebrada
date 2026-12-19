<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\CultureCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CulturePost extends Model
{
    protected $fillable = ['user_id', 'culture_profile_id', 'culture_group_id', 'kind', 'body', 'work_title', 'link_url', 'link_platform', 'show_id', 'status', 'hidden_reason', 'likes_count', 'comments_count', 'comments_closed'];

    protected function casts(): array
    {
        return ['comments_closed' => 'boolean'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CultureProfile::class, 'culture_profile_id');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CultureGroup::class, 'culture_group_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(CultureMember::class, 'user_id', 'user_id');
    }

    public function media(): HasMany
    {
        return $this->hasMany(CultureMedia::class, 'owner_id')->where('owner_type', 'post')->orderBy('position');
    }

    public function show(): BelongsTo
    {
        return $this->belongsTo(CultureShow::class, 'show_id');
    }

    /** $liked: ids de posts que quem vê curtiu. */
    public function toApiArray(array $liked = [], ?int $viewer = null): array
    {
        $p = $this->profile;

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'body' => $this->body,
            'work_title' => $this->work_title,
            'link' => $this->link_url ? ['url' => $this->link_url, 'platform' => $this->link_platform, 'label' => CultureCatalog::PLATFORMS[$this->link_platform][0] ?? 'Link', 'embed' => CultureCatalog::embed((string) $this->link_platform, $this->link_url)] : null,
            'media' => $this->media->where('status', 'ready')->map->toApiArray()->values(),
            'author' => $p ? ['type' => 'profile', 'name' => $p->name, 'url_path' => "/@{$p->slug}", 'avatar' => $p->avatar?->status === 'ready' ? $p->avatar->toApiArray()['thumb'] : null, 'verified' => (bool) $p->verified_at, 'kind_label' => CultureCatalog::KINDS[$p->kind] ?? null]
                : ['type' => 'member', 'name' => $this->author?->display_name ?? 'Participante', 'url_path' => null, 'avatar' => null, 'verified' => false, 'kind_label' => null],
            'group' => $this->group ? ['slug' => $this->group->slug, 'name' => $this->group->name, 'url_path' => "/grupos/{$this->group->slug}"] : null,
            'show' => $this->show ? $this->show->card() : null,
            'likes_count' => $this->likes_count,
            'comments_count' => $this->comments_count,
            'comments_closed' => $this->comments_closed,
            'liked' => in_array($this->id, $liked, true),
            'mine' => $viewer !== null && $viewer === $this->user_id,
            'hidden' => $this->status === 'hidden',
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
