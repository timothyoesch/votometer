<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A guest was banned or their link revoked: open pages reload and leave.
 */
class GuestAccessEnded implements ShouldBroadcastNow
{
    use Dispatchable;

    public function __construct(private readonly string $guestId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel("guest.{$this->guestId}");
    }

    public function broadcastAs(): string
    {
        return 'access.ended';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
