<?php

namespace App\Domains\Mecanica\Jobs;

use App\Domains\Mecanica\Models\Notification;
use App\Domains\Mecanica\Services\MeNotifier;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Entrega um aviso ao servidor de e-mail. Só vira "enviado" quando o servidor aceita. */
class SendNoticeEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $noticeId) {}

    public function handle(MeNotifier $notifier): void
    {
        if ($n = Notification::with('booking.workshop')->where('status', 'queued')->find($this->noticeId)) {
            $notifier->deliver($n);
        }
    }
}
