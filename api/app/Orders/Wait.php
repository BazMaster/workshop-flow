<?php

declare(strict_types=1);

namespace App\Orders;

use App\Scheduling\Day;

/** The answer to "what else does this stage wait for?" */
final readonly class Wait
{
    /**
     * @param  Day|null  $until  the stage cannot start before this day
     * @param  bool  $dateUnknown  something has no date yet, so the forecast is not confirmed
     * @param  list<string>  $missing  names for the history of a stage that starts without them
     */
    public function __construct(
        public ?Day $until = null,
        public bool $dateUnknown = false,
        public array $missing = [],
    ) {}
}
