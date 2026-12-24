<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;

final class ClosedDayPolicy
{
    /** One closed day moves the dates of all orders. */
    public function change(Person $person): bool
    {
        return $person->isManager();
    }
}
