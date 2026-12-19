<?php

namespace App\Domains\Pros\Models;

use App\Domains\Pros\Support\ProCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Certificado, certificação, diploma, NR, curso técnico ou prêmio do profissional. */
class ProCredential extends Model
{
    protected $fillable = ['pro_profile_id', 'type', 'title', 'issuer', 'year', 'month', 'hours', 'valid_until', 'credential_code', 'description', 'media_id', 'sort', 'verified_at', 'verified_by'];

    protected function casts(): array
    {
        return ['valid_until' => 'date', 'verified_at' => 'datetime'];
    }

    public function profile(): BelongsTo
    {
        return $this->belongsTo(ProProfile::class, 'pro_profile_id');
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(ProMedia::class, 'media_id');
    }

    public function expired(): bool
    {
        return $this->valid_until !== null && $this->valid_until->endOfDay()->isPast();
    }

    public function card(bool $owner = false): array
    {
        return [
            'id' => $this->id, 'type' => $this->type, 'type_label' => ProCatalog::CREDENTIAL_TYPES[$this->type] ?? $this->type,
            'title' => $this->title, 'issuer' => $this->issuer, 'year' => $this->year, 'month' => $this->month, 'hours' => $this->hours,
            'valid_until' => $this->valid_until?->toDateString(), 'expired' => $this->expired(), 'credential_code' => $this->credential_code,
            'description' => $this->description, 'verified' => $this->verified_at !== null,
            'photo' => $this->media && ($owner || $this->media->status === 'ready') ? $this->media->toApiArray() : null,
        ];
    }
}
