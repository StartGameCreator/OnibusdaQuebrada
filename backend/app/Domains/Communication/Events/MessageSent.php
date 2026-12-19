<?php

namespace App\Domains\Communication\Events;

use App\Domains\Communication\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Canais privados: a central da empresa (company.{id}) e o profissional (user.{id}). */
class MessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly Message $message,
        public readonly int $companyId,
        public readonly int $driverUserId,
    ) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('company.'.$this->companyId), new PrivateChannel('user.'.$this->driverUserId)];
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }

    public function broadcastWith(): array
    {
        return $this->message->toApiArray();
    }
}
