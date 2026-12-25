<?php

declare(strict_types=1);

namespace App\Materials;

use App\Access\Person;
use App\Access\Role;
use App\Orders\Stage;

/**
 * What each role may do with materials. The table is in docs/permissions.md.
 */
final class MaterialPolicy
{
    /** Add, change and remove. */
    public function change(Person $person): bool
    {
        return in_array($person->role, [Role::Manager, Role::Designer], true);
    }

    /** The list of a stage in progress is what the shop works with, so the designer does not change it any more. */
    public function changeAfterStart(Person $person): bool
    {
        return $person->isManager();
    }

    /** A date moves the finish of the order. */
    public function setDate(Person $person): bool
    {
        return $person->isManager();
    }

    /** Mark as arrived, and take the mark back. */
    public function arrive(Person $person, Stage $stage): bool
    {
        return $person->role === Role::Designer || $person->role->worksFor($stage->team);
    }
}
