<?php

namespace App\Domains\Events\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Foto do Eventos em WebP (galeria, flyer, avatar). */
class EvMedia extends Model
{
    protected $table = 'ev_media';

    protected $fillable = ['owner_type', 'owner_id', 'role', 'uuid', 'position', 'status', 'tmp_path', 'widths', 'width', 'height', 'original_bytes', 'webp_bytes', 'placeholder', 'caption', 'error', 'hidden_at', 'hidden_reason', 'likes_count', 'downloads', 'tags_count'];

    protected function casts(): array
    {
        return ['widths' => 'array', 'hidden_at' => 'datetime'];
    }

    public function path(int $w): string
    {
        return "eventos/{$this->owner_type}/{$this->owner_id}/{$this->uuid}-{$w}.webp";
    }

    public function visible(): bool
    {
        return $this->status === 'ready' && $this->hidden_at === null;
    }

    public function scopeVisible($q)
    {
        return $q->where('status', 'ready')->whereNull('hidden_at');
    }

    public function toApiArray(bool $owner = false): array
    {
        $disk = Storage::disk(config('onibus.realestate.photo_disk'));
        $src = collect($this->widths ?? [])->sort()->mapWithKeys(fn ($w) => [(int) $w => $disk->url($this->path((int) $w))]);

        return [
            'id' => $this->id, 'status' => $this->status, 'position' => $this->position, 'width' => $this->width, 'height' => $this->height, 'placeholder' => $this->placeholder,
            'srcset' => $src->map(fn ($u, $w) => "$u {$w}w")->values()->implode(', '), 'url' => $src->get(1600) ?? $src->last(), 'thumb' => $src->first(), 'large' => $src->last(),
            'caption' => $this->caption, 'likes' => $this->likes_count, 'tags' => $this->tags_count,
        ] + ($owner ? ['error' => $this->status === 'failed' ? $this->error : null, 'hidden' => $this->hidden_at !== null, 'hidden_reason' => $this->hidden_reason, 'downloads' => $this->downloads, 'webp_bytes' => $this->webp_bytes, 'original_bytes' => $this->original_bytes] : []);
    }
}
