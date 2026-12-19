<?php

namespace App\Domains\Communication\Events;

use App\Domains\Communication\Models\ChatMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Canal privado da sala (só membros). O conteúdo de mídia vai como URL temporária. */
class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly ChatMessage $message) {}

    public function broadcastOn(): array
    {
        return [new PrivateChannel('chat.room.'.$this->message->chat_room_id)];
    }

    public function broadcastAs(): string
    {
        return 'chat.message';
    }

    public function broadcastWith(): array
    {
        return $this->message->toApiArray();
    }
}
