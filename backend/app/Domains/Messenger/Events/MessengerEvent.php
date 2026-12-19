<?php

namespace App\Domains\Messenger\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Evento do Messenger no canal pessoal user.{id} (já autorizado em routes/channels.php).
 * Nomes: messenger.message, messenger.message.updated, messenger.read, messenger.typing,
 * messenger.invite, messenger.connection.
 */
class MessengerEvent implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param int[] $userIds */
    public function __construct(public readonly string $name, public readonly array $payload, public readonly array $userIds) {}

    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel('user.'.$id), array_values(array_unique($this->userIds)));
    }

    public function broadcastAs(): string
    {
        return $this->name;
    }

    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
