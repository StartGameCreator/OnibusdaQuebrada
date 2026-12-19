<?php

namespace App\Domains\RadioChat\Events;

use App\Domains\RadioChat\Models\RadioChatMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Canal público da sala: qualquer visitante pode ler; só logados escrevem (via API). */
class RadioChatMessagePosted implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly RadioChatMessage $message) {}

    public function broadcastOn(): array
    {
        return [new Channel('radio.chat.'.$this->message->room->slug)];
    }

    public function broadcastAs(): string
    {
        return 'message.posted';
    }

    public function broadcastWith(): array
    {
        return $this->message->toApiArray();
    }
}
