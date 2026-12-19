<?php

namespace App\Domains\Pros\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ProMedia extends Model
{
    protected $table = 'pro_media';

    protected $fillable = ['owner_type', 'owner_id', 'role', 'uuid', 'position', 'status', 'tmp_path', 'widths', 'width', 'height', 'original_bytes', 'webp_bytes', 'placeholder', 'alt', 'pro_category_id', 'error'];

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }

    public function path(int $w): string
    {
        return "profissionais/{$this->owner_type}/{$this->owner_id}/{$this->uuid}-{$w}.webp";
    }

    public function toApiArray(): array
    {
        $disk = Storage::disk(config('onibus.realestate.photo_disk'));
        $src = collect($this->widths ?? [])->mapWithKeys(fn ($w) => [$w => $disk->url($this->path((int) $w))]);

        return [
            'id' => $this->id, 'status' => $this->status, 'position' => $this->position, 'width' => $this->width, 'height' => $this->height, 'placeholder' => $this->placeholder,
            'srcset' => $src->map(fn ($u, $w) => "$u {$w}w")->values()->implode(', '), 'url' => $src->last(), 'thumb' => $src->first(),
            'error' => $this->status === 'failed' ? $this->error : null, 'caption' => $this->alt, 'category_id' => $this->pro_category_id,
        ];
    }
}
