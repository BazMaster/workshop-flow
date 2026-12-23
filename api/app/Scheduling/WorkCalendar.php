<?php

declare(strict_types=1);

namespace App\Scheduling;

/**
 * Knows on which days the workshop works: Monday to Friday, except holidays.
 */
final readonly class WorkCalendar
{
    /** @var array<string, true> */
    private array $holidays;

    /**
     * @param  list<Day>  $holidays
     */
    public function __construct(array $holidays = [])
    {
        $this->holidays = array_fill_keys(array_map(fn (Day $day) => $day->toString(), $holidays), true);
    }

    public function isOpen(Day $day): bool
    {
        return ! $day->isWeekend() && ! isset($this->holidays[$day->toString()]);
    }

    /** The day itself if the workshop works, otherwise the next working day. */
    public function openDayFrom(Day $day): Day
    {
        while (! $this->isOpen($day)) {
            $day = $day->plus(1);
        }

        return $day;
    }

    public function openDayAfter(Day $day): Day
    {
        return $this->openDayFrom($day->plus(1));
    }

    /** The last day of work that starts on $start and takes $workingDays. One day of work ends on the day it starts. */
    public function finishOf(Day $start, int $workingDays): Day
    {
        $day = $this->openDayFrom($start);

        for ($done = 1; $done < $workingDays; $done++) {
            $day = $this->openDayAfter($day);
        }

        return $day;
    }

    /** How many working days $to is after $from. Negative if it is earlier. */
    public function workingDaysBetween(Day $from, Day $to): int
    {
        if ($from->isAfter($to)) {
            return -$this->workingDaysBetween($to, $from);
        }

        $count = 0;

        while ($to->isAfter($from)) {
            $from = $from->plus(1);
            $count += $this->isOpen($from) ? 1 : 0;
        }

        return $count;
    }

    /** Working days after the promised day. Finishing on a closed day after it still counts as one day late. */
    public function daysLate(Day $due, Day $finish): int
    {
        return $finish->isAfter($due) ? max(1, $this->workingDaysBetween($due, $finish)) : 0;
    }
}
