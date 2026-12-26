<?php

namespace App\Domains\Mecanica\Jobs;

use App\Domains\Mecanica\Models\Booking;
use App\Domains\Mecanica\Services\GoogleAgenda;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/** Envia um agendamento ao Google Agenda. Se falhar, fica pendente e a rotina de reconciliação tenta de novo. */
class SyncBooking implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $bookingId) {}

    public function handle(GoogleAgenda $agenda): void
    {
        if ($b = Booking::find($this->bookingId)) {
            $agenda->push($b);
        }
    }
}
