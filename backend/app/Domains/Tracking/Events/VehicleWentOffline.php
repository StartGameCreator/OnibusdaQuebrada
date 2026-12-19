<?php

namespace App\Domains\Tracking\Events;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

class VehicleWentOffline implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(
        public readonly int $vehicleId,
        public readonly int $lineId,
        public readonly string $reason,
    ) {}

    public function broadcastOn(): array
    {
        return [new Channel('tracking.live'), new Channel('tracking.line.'.$this->lineId)];
    }

    public function broadcastAs(): string
    {
        return 'vehicle.offline';
    }

    public function broadcastWith(): array
    {
        return ['vehicle_id' => $this->vehicleId, 'line_id' => $this->lineId, 'reason' => $this->reason];
    }
}
