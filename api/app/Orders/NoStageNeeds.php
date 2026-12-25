<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use Illuminate\Support\Collection;

/** No module: a stage waits only for the stages before it. */
final class NoStageNeeds implements StageNeeds
{
    public function load(Collection $stages): void {}

    public function waitOf(Stage $stage): Wait
    {
        return new Wait;
    }

    public function describe(Person $person, Order $order, Stage $stage): array
    {
        return [];
    }
}
