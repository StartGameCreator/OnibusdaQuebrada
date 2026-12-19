<?php

namespace App\Domains\Culture\Models;

use App\Domains\Culture\Support\ResumeCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CultureCredential extends Model
{
    protected $fillable = ['culture_profile_id', 'type', 'title', 'issuer', 'year', 'month', 'level', 'credential_code', 'url', 'description', 'media_id', 'sort', 'verified_at', 'verified_by'];

    protected function casts(): array
    {
        return ['verified_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(CultureProfile::class, 'culture_profile_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(CultureMedia::class, 'media_id');
    }

    public function toApiArray(): array
    {
        return [
            ...$this->only(['id', 'type', 'title', 'issuer', 'year', 'month', 'level', 'credential_code', 'url', 'description', 'sort']),
            'type_label' => ResumeCatalog::CREDENTIAL_TYPES[$this->type] ?? $this->type,
            'verified' => (bool) $this->verified_at,
            'image' => $this->media?->status === 'ready' ? $this->media->toApiArray() : null,
            'image_status' => $this->media?->status,
        ];
    }
}
