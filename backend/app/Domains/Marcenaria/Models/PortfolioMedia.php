<?php

namespace App\Domains\Marcenaria\Models;

use App\Domains\Learning\Services\CourseVideo;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Fotos (WebP, sem metadados) e vídeos incorporados (iframe; o vídeo fica na plataforma de origem). */
class PortfolioMedia extends Model
{
    protected $table = 'mc_portfolio_media';

    protected $fillable = ['workshop_id', 'portfolio_id', 'role', 'kind', 'uuid', 'status', 'widths', 'width', 'height', 'original_bytes', 'webp_bytes', 'placeholder', 'tmp_path',
        'error', 'alt', 'video_provider', 'video_id', 'video_url', 'position'];

    protected $hidden = ['tmp_path'];

    protected function casts(): array
    {
        return ['widths' => 'array'];
    }

    public function path(int $w): string
    {
        return "marcenaria/{$this->workshop_id}/{$this->uuid}-{$w}.webp";
    }

    public function toApiArray(): array
    {
        if ($this->kind === 'video') {
            return ['id' => $this->id, 'kind' => 'video', 'status' => $this->status, 'position' => $this->position, 'caption' => $this->alt,
                'video' => $this->video_provider && $this->video_id ? CourseVideo::toArray($this->video_provider, $this->video_id) : null, 'source_url' => $this->video_url];
        }
        $disk = Storage::disk(config('onibus.realestate.photo_disk'));
        $src = collect($this->widths ?? [])->mapWithKeys(fn ($w) => [$w => $disk->url($this->path((int) $w))]);

        return [
            'id' => $this->id, 'kind' => 'photo', 'status' => $this->status, 'position' => $this->position, 'width' => $this->width, 'height' => $this->height,
            'placeholder' => $this->placeholder, 'srcset' => $src->map(fn ($u, $w) => "$u {$w}w")->values()->implode(', '), 'url' => $src->last(), 'thumb' => $src->first(),
            'caption' => $this->alt, 'error' => $this->status === 'failed' ? $this->error : null,
        ];
    }
}
