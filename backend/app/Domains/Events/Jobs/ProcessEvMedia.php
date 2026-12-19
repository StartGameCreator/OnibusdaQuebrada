<?php

namespace App\Domains\Events\Jobs;

use App\Domains\Events\Models\EvMedia;
use App\Domains\Events\Services\EvMediaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessEvMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 180;

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('media');
    }

    public function handle(EvMediaService $media): void
    {
        $m = EvMedia::find($this->mediaId);
        if ($m && $m->status === 'processing') {
            $media->process($m);
        }
    }
}
