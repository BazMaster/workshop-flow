<?php

declare(strict_types=1);

namespace App\Orders;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells open browsers that an order is new or has changed.
 *
 * It carries no order data: browsers ask the API, which knows what each person may see.
 * It is sent only after the change is saved, and a broken WebSocket server does not break saving (ShouldRescue).
 */
final class OrderChanged implements ShouldBroadcastNow, ShouldDispatchAfterCommit, ShouldRescue
{
    use Dispatchable;

    public function __construct(public readonly int $id, public readonly int $version) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('board');
    }

    public function broadcastAs(): string
    {
        return 'order.changed';
    }

    /** @return array{id: int, version: int} */
    public function broadcastWith(): array
    {
        return ['id' => $this->id, 'version' => $this->version];
    }
}
