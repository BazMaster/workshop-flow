<?php

declare(strict_types=1);

namespace App\Scheduling;

final readonly class StageDates
{
    public function __construct(public Day $start, public Day $finish) {}
}
