<?php

namespace App\Domains\Carangos\Jobs;

use App\Domains\Carangos\Models\CarEventPhoto;
use App\Domains\Carangos\Services\CarEventPhotoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessCarEventPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $photoId)
    {
        $this->onQueue('media');
    }

    public function handle(CarEventPhotoService $photos): void
    {
        $p = CarEventPhoto::find($this->photoId);
        if ($p && $p->status === 'processing') {
            $photos->process($p);
        }
    }
}
