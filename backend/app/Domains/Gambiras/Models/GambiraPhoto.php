<?php

namespace App\Domains\Gambiras\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class GambiraPhoto extends Model
{
    protected $fillable = ['gambira_listing_id', 'uuid', 'position', 'status', 'tmp_path', 'widths', 'width', 'height', 'original_bytes', 'webp_bytes', 'placeholder', 'error'];

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }

    public function listing(): BelongsTo
    {
        return $this->belongsTo(GambiraListing::class, 'gambira_listing_id');
    }

    public function path(int $w): string
    {
        return "gambiras/{$this->gambira_listing_id}/{$this->uuid}-{$w}.webp";
    }

    public function toApiArray(): array
    {
        $disk = Storage::disk(config('onibus.realestate.photo_disk'));
        $src = collect($this->widths ?? [])->mapWithKeys(fn ($w) => [$w => $disk->url($this->path((int) $w))]);

        return [
            'id' => $this->id, 'status' => $this->status, 'position' => $this->position, 'width' => $this->width, 'height' => $this->height,
            'placeholder' => $this->placeholder, 'srcset' => $src->map(fn ($u, $w) => "$u {$w}w")->values()->implode(', '),
            'url' => $src->last(), 'thumb' => $src->first(), 'error' => $this->status === 'failed' ? $this->error : null, 'caption' => null,
        ];
    }
}
