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

    /** Real dates decide who was late, so the team that was late does not change them. See decision 6. */
    public function correctDates(Person $person): bool
    {
        return $person->isManager();
    }
}
