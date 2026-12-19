<?php

namespace App\Domains\Occurrence\Events;

use App\Domains\Occurrence\Models\Occurrence;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Canal público `occurrences`: conteúdo sem identidade de quem relatou. */
class OccurrenceChanged implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly Occurrence $occurrence, public readonly string $change) {}

    public function broadcastOn(): array
    {
        return [new Channel('occurrences')];
    }

    public function broadcastAs(): string
    {
        return 'occurrence.'.$this->change; // reported, updated, removed
    }

    public function broadcastWith(): array
    {
        return $this->occurrence->toPublicArray();
    }
}
