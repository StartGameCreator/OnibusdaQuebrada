<?php

namespace App\Domains\Delivery\Jobs;

use App\Domains\Delivery\Models\Notice;
use App\Domains\Delivery\Services\DlNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;

/** Entrega um aviso por e-mail ou no aparelho. E-mail só vira "enviado" quando o servidor aceita. */
class SendNotice implements ShouldQueue, ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $noticeId) {}

    public function handle(DlNotifier $notifier): void
    {
        if ($n = Notice::where('status', 'queued')->find($this->noticeId)) {
            $notifier->deliver($n);
        }
    }
}
