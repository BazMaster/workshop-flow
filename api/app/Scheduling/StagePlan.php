<?php

declare(strict_types=1);

namespace App\Scheduling;

/**
 * Everything the calculation needs to know about one stage.
 */
final readonly class StagePlan
{
    /**
     * @param  list<int|string>  $dependsOn  keys of the stages that must be finished first
     */
    public function __construct(
        public int|string $key,
        public string $name,
        public int $durationDays,
        public array $dependsOn = [],
        public int $delayDays = 0,
        public ?Day $notBefore = null,
        public ?Day $holdUntil = null,
        public ?Day $startedOn = null,
        public ?Day $finishedOn = null,
    ) {}
}
