<?php

namespace App\Domains\Culture\Jobs;

use App\Domains\Culture\Models\CultureMedia;
use App\Domains\Culture\Services\CultureMediaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessCultureMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('media');
    }

    public function handle(CultureMediaService $media): void
    {
        $m = CultureMedia::find($this->mediaId);
        if ($m && $m->status === 'processing') {
            $media->process($m);
        }
    }
}
