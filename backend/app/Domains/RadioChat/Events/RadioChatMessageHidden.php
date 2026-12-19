<?php

namespace App\Domains\RadioChat\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class RadioChatMessageHidden implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly string $roomSlug, public readonly int $messageId, public readonly bool $hidden = true) {}

    public function broadcastOn(): array
    {
        return [new Channel('radio.chat.'.$this->roomSlug)];
    }

    public function broadcastAs(): string
    {
        return 'message.hidden';
    }

    public function broadcastWith(): array
    {
        return ['id' => $this->messageId, 'hidden' => $this->hidden];
    }
}
