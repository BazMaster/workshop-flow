<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Team;
use App\Scheduling\Day;
use App\Scheduling\StagePlan;

/** One stage as it was typed into the order form. */
final readonly class PlanStage
{
    /**
     * @param  string  $key  the id of an existing stage, or any other text for a new one
     * @param  list<string>  $dependsOn  keys
     */
    public function __construct(
        public string $key,
        public string $name,
        public Team $team,
        public int $durationDays,
        public ?Day $notBefore,
        public array $dependsOn,
    ) {}

    public function toStagePlan(): StagePlan
    {
        return new StagePlan($this->key, $this->name, $this->durationDays, $this->dependsOn);
    }
}
