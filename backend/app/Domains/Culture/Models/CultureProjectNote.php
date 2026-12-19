<?php

namespace App\Domains\Culture\Models;

use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureProjectNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['culture_project_id', 'user_id', 'body', 'internal'];

    protected function casts(): array
    {
        return ['internal' => 'boolean', 'created_at' => 'datetime'];
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function toApiArray(int $ownerId): array
    {
        return ['id' => $this->id, 'body' => $this->body, 'internal' => $this->internal, 'from_team' => $this->user_id !== $ownerId, 'author' => $this->author?->name, 'created_at' => $this->created_at?->toIso8601String()];
    }
}
