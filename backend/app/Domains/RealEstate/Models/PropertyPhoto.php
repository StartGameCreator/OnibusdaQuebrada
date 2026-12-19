<?php

namespace App\Domains\RealEstate\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class PropertyPhoto extends Model
{
    protected $fillable = ['property_id', 'uuid', 'position', 'status', 'tmp_path', 'widths', 'width', 'height', 'original_bytes', 'webp_bytes', 'caption', 'placeholder', 'error'];

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }

    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    public function path(int $width): string
    {
        return "imoveis/{$this->property_id}/{$this->uuid}-{$width}.webp";
    }

    /** URLs WebP prontas para srcset. */
    public function toApiArray(): array
    {
        $disk = Storage::disk(config('onibus.realestate.photo_disk'));
        $widths = $this->widths ?? [];
        $src = collect($widths)->mapWithKeys(fn ($w) => [$w => $disk->url($this->path((int) $w))]);

        return [
            'id' => $this->id,
            'status' => $this->status,
            'position' => $this->position,
            'caption' => $this->caption,
            'width' => $this->width,
            'height' => $this->height,
            'placeholder' => $this->placeholder,
            'srcset' => $src->map(fn ($url, $w) => "$url {$w}w")->values()->implode(', '),
            'url' => $src->last(),
            'thumb' => $src->first(),
            'error' => $this->status === 'failed' ? $this->error : null,
        ];
    }
}
