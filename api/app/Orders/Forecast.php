<?php

declare(strict_types=1);

namespace App\Orders;

use App\Scheduling\Schedule;
use App\Scheduling\Scheduler;
use App\Workshop\Workshop;

/**
 * Connects saved orders with the calculation in App\Scheduling.
 */
final readonly class Forecast
{
    public function __construct(private Workshop $workshop) {}

    /** A cancelled order has no forecast. */
    public function of(Order $order): ?Schedule
    {
        if ($order->state() === OrderState::Cancelled) {
            return null;
        }

        return (new Scheduler($this->workshop->calendar()))->calculate(
            $order->start_date,
            $this->workshop->today(),
            array_values($order->stages->map(fn (Stage $stage) => $stage->toPlan())->all()),
        );
    }
}
