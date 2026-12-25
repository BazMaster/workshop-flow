<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Scheduling\Schedule;
use App\Scheduling\Scheduler;
use App\Workshop\Workshop;

/**
 * Connects saved orders with the calculation in App\Scheduling, and with the module that knows what stages need.
 */
final readonly class Forecast
{
    public function __construct(private Workshop $workshop, private StageNeeds $needs) {}

    /**
     * Prepares many orders at once. Without it every order asks the database for itself.
     *
     * @param  iterable<Order>  $orders
     */
    public function load(iterable $orders): void
    {
        $this->needs->load(collect($orders)->flatMap(fn (Order $order) => $order->stages));
    }

    /** A cancelled order has no forecast. */
    public function of(Order $order): ?Schedule
    {
        if ($order->state() === OrderState::Cancelled) {
            return null;
        }

        $this->load([$order]);

        return (new Scheduler($this->workshop->calendar()))->calculate(
            $order->start_date,
            $this->workshop->today(),
            array_values($order->stages->map(fn (Stage $stage) => $stage->toPlan($this->waitOf($stage)->until))->all()),
        );
    }

    /** False if a stage that has not started waits for something without a date. Nobody invents that date. */
    public function isConfirmed(Order $order): bool
    {
        return $order->stages->doesntContain(
            fn (Stage $stage) => $stage->status() === StageStatus::ToDo && $this->waitOf($stage)->dateUnknown,
        );
    }

    public function waitOf(Stage $stage): Wait
    {
        return $this->needs->waitOf($stage);
    }

    /** @return array<string, mixed> */
    public function describeNeeds(Person $person, Order $order, Stage $stage): array
    {
        return $this->needs->describe($person, $order, $stage);
    }
}
