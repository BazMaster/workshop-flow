<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\Entry;
use App\Audit\History;
use Closure;
use Illuminate\Support\Facades\DB;

/**
 * The only way to change an order.
 *
 * Every change goes through the same steps: lock the order, compare the version, change it,
 * write history, tell the open browsers. So no change can forget one of them.
 */
final readonly class ChangeOrder
{
    public function __construct(private Forecast $forecast) {}

    /**
     * @param  int  $seenVersion  the version that the person was looking at
     * @param  Closure(Order): (Entry|null)  $change  gets the locked order; returns null if there was nothing to change
     */
    public function run(int $orderId, Person $person, int $seenVersion, Closure $change): Order
    {
        return DB::transaction(function () use ($orderId, $person, $seenVersion, $change): Order {
            // A second request for the same order waits here until the first one is saved.
            $order = Order::query()->lockForUpdate()->findOrFail($orderId);

            if ($order->version !== $seenVersion) {
                throw new OrderChangedMeanwhile($orderId, $seenVersion);
            }

            $order->load(Order::DETAILS);
            $before = $this->forecast->of($order)?->finish;
            $entry = $change($order);
            $order->load(Order::DETAILS);

            if ($entry === null) {
                return $order;
            }

            $allDone = $order->stages->every(fn (Stage $stage) => $stage->status() === StageStatus::Done);
            $order->completed_at = $allDone ? $order->completed_at ?? now()->toImmutable() : null;
            $order->version++;
            $order->save();

            History::write($order, $person, $entry, $before, $this->forecast->of($order)?->finish);
            OrderChanged::dispatch($order->id, $order->version);

            return $order;
        });
    }
}
