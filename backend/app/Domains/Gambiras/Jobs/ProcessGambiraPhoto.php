<?php

namespace App\Domains\Gambiras\Jobs;

use App\Domains\Gambiras\Models\GambiraPhoto;
use App\Domains\Gambiras\Services\GambiraPhotoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessGambiraPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $photoId)
    {
        $this->onQueue('media');
    }

    public function handle(GambiraPhotoService $photos): void
    {
        $p = GambiraPhoto::find($this->photoId);
        if ($p && $p->status === 'processing') {
            $photos->process($p);
        }
    }
}
