<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;

final class StagePolicy
{
    /** Start, finish, report a delay, put on hold. */
    public function work(Person $person, Stage $stage): bool
    {
        return $person->role->worksFor($stage->team);
    }

    public function stepBack(Person $person): bool
    {
        return $person->isManager();
    }
}
