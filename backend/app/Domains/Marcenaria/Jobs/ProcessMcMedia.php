<?php

namespace App\Domains\Marcenaria\Jobs;

use App\Domains\Marcenaria\Models\PortfolioMedia;
use App\Domains\Marcenaria\Services\McMediaService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProcessMcMedia implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 120;

    public function __construct(public readonly int $mediaId)
    {
        $this->onQueue('media');
    }

    public function handle(McMediaService $media): void
    {
        $m = PortfolioMedia::find($this->mediaId);
        if ($m && $m->status === 'processing') {
            $media->process($m);
        }
    }
}
