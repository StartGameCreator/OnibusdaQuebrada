<?php

namespace App\Domains\Events\Models;

use App\Domains\Geolocation\Models\Municipality;
use App\Domains\Identity\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fotógrafo ou produtor de eventos cadastrado (aprovado pela equipe). */
class EvPartner extends Model
{
    public const KINDS = ['photographer' => 'Fotógrafo(a) / filmmaker', 'producer' => 'Produtor(a) / casa de eventos'];

    protected $fillable = ['user_id', 'kind', 'slug', 'name', 'bio', 'instagram', 'municipality_id', 'avatar_media_id', 'status', 'review_note', 'reviewed_by', 'reviewed_at'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function municipality(): BelongsTo
    {
        return $this->belongsTo(Municipality::class);
    }

    public function avatar(): BelongsTo
    {
        return $this->belongsTo(EvMedia::class, 'avatar_media_id');
    }

    public function approved(): bool
    {
        return $this->status === 'approved';
    }

    public function card(): array
    {
        return [
            'id' => $this->id, 'slug' => $this->slug, 'name' => $this->name, 'kind' => $this->kind, 'kind_label' => self::KINDS[$this->kind] ?? $this->kind,
            'bio' => $this->bio, 'instagram' => $this->instagram, 'city' => $this->municipality ? "{$this->municipality->name} - {$this->municipality->uf}" : null,
            'avatar' => $this->avatar?->visible() ? $this->avatar->toApiArray() : null, 'url_path' => "/parceiro/{$this->slug}", 'user_id' => $this->user_id,
        ];
    }
}
