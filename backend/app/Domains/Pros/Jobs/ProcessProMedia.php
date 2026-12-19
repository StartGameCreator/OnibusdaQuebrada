<?php

namespace App\Domains\Pros\Jobs;

use App\Domains\Pros\Models\ProMedia;
use App\Domains\Pros\Services\ProMediaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessProMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('media');
    }

    public function handle(ProMediaService $media): void
    {
        $m = ProMedia::find($this->mediaId);
        if ($m && $m->status === 'processing') {
            $media->process($m);
        }
    }
}
