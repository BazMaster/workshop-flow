<?php

declare(strict_types=1);

namespace App\Scheduling;

use InvalidArgumentException;

/**
 * Calculates the dates of an order. The rules are described in docs/domain.md.
 *
 * It has no clock and no database: the same input always gives the same dates.
 */
final readonly class Scheduler
{
    public function __construct(private WorkCalendar $calendar) {}

    /**
     * @param  list<StagePlan>  $stages
     *
     * @throws CircularDependency
     */
    public function calculate(Day $orderStart, Day $today, array $stages): Schedule
    {
        if ($stages === []) {
            throw new InvalidArgumentException('An order needs at least one stage.');
        }

        $dates = [];

        foreach (DependencyOrder::sort($stages) as $stage) {
            $dates[$stage->key] = $this->datesOf($stage, $orderStart, $today, $dates);
        }

        $finishes = array_values(array_map(fn (StageDates $stage) => $stage->finish, $dates));

        return new Schedule($dates, Day::latest(...$finishes));
    }

    /**
     * @param  array<int|string, StageDates>  $dates  dates of the stages before this one
     */
    private function datesOf(StagePlan $stage, Day $orderStart, Day $today, array $dates): StageDates
    {
        if ($stage->startedOn === null) {
            $start = $this->calendar->openDayFrom(Day::latest(
                $today,
                $orderStart,
                $stage->notBefore,
                $stage->holdUntil,
                ...array_map(fn (int|string $key) => $this->calendar->openDayAfter($dates[$key]->finish), $stage->dependsOn),
            ));

            return new StageDates($start, $this->calendar->finishOf($start, $stage->durationDays));
        }

        if ($stage->finishedOn !== null) {
            return new StageDates($stage->startedOn, $stage->finishedOn);
        }

        // Work that is not finished today cannot have finished earlier.
        $planned = $this->calendar->finishOf($stage->startedOn, $stage->durationDays + $stage->delayDays);

        return new StageDates($stage->startedOn, Day::latest($planned, $this->calendar->openDayFrom($today)));
    }
}
