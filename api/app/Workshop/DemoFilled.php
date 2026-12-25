<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Scheduling\Day;
use Closure;
use Illuminate\Foundation\Events\Dispatchable;

/** The invented orders are saved, and the clock shows the day before today. A module may add its own invented data now. */
final class DemoFilled
{
    use Dispatchable;

    /**
     * @param  Closure(int): Day  $day  the day that is so many working days away from today
     */
    public function __construct(public readonly Closure $day) {}
}
