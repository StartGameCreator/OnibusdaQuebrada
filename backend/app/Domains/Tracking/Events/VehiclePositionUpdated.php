<?php

namespace App\Domains\Tracking\Events;

use App\Domains\Tracking\Data\LivePosition;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Canais públicos: o conteúdo descreve só o veículo, nunca o profissional. */
class VehiclePositionUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(public readonly LivePosition $position) {}

    public function broadcastOn(): array
    {
        return [
            new Channel('tracking.live'),
            new Channel('tracking.line.'.$this->position->lineId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'vehicle.position';
    }

    public function broadcastWith(): array
    {
        return $this->position->toPublicArray();
    }
}
