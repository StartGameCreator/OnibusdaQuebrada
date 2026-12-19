<?php

namespace App\Domains\Culture\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureComment extends Model
{
    protected $fillable = ['culture_post_id', 'user_id', 'body', 'status'];

    public function author(): BelongsTo
    {
        return $this->belongsTo(CultureMember::class, 'user_id', 'user_id');
    }

    public function toApiArray(?int $viewer = null, array $profilesByUser = []): array
    {
        $p = $profilesByUser[$this->user_id] ?? null;

        return [
            'id' => $this->id, 'body' => $this->body, 'created_at' => $this->created_at?->toIso8601String(), 'mine' => $viewer === $this->user_id,
            'author' => $p ? ['name' => $p['name'], 'url_path' => $p['url_path'], 'verified' => $p['verified']] : ['name' => $this->author?->display_name ?? 'Participante', 'url_path' => null, 'verified' => false],
        ];
    }
}
