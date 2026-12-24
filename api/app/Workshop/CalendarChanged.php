<?php

declare(strict_types=1);

namespace App\Workshop;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells open browsers that a day was closed or opened, so the dates of any order may be different now.
 *
 * Sent in the same way as OrderChanged: after the save, without data, and a broken WebSocket server does not matter.
 */
final class CalendarChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('board');
    }

    public function broadcastAs(): string
    {
        return 'calendar.changed';
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return [];
    }
}
