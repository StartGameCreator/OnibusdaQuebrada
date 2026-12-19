<?php

namespace App\Domains\Carangos\Jobs;

use App\Domains\Carangos\Models\CarPhoto;
use App\Domains\Carangos\Services\CarPhotoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessCarPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $photoId)
    {
        $this->onQueue('media');
    }

    public function handle(CarPhotoService $photos): void
    {
        $p = CarPhoto::find($this->photoId);
        if ($p && $p->status === 'processing') {
            $photos->process($p);
        }
    }
}
