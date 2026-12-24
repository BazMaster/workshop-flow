<?php

declare(strict_types=1);

namespace App\Scheduling;

/**
 * The calculated dates of one order.
 */
final readonly class Schedule
{
    /**
     * @param  array<int|string, StageDates>  $stages  dates by stage key
     * @param  Day  $finish  the latest finish of all stages
     */
    public function __construct(public array $stages, public Day $finish) {}
}
