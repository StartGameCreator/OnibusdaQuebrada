<?php

namespace App\Domains\RealEstate\Jobs;

use App\Domains\RealEstate\Models\PropertyPhoto;
use App\Domains\RealEstate\Services\PhotoService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Converte a foto enviada em WebP fora da requisição (fila "media"). */
class ProcessPropertyPhoto implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $photoId)
    {
        $this->onQueue('media');
    }

    public function handle(PhotoService $photos): void
    {
        $photo = PropertyPhoto::find($this->photoId);
        if ($photo && $photo->status === 'processing') {
            $photos->process($photo);
        }
    }
}
