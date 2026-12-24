<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Access\Role;

/**
 * What each role may do with an order. The table is in docs/permissions.md.
 *
 * It answers only "may this role do it". Whether it is possible right now is checked by the rules of the order.
 */
final class OrderPolicy
{
    public function create(Person $person): bool
    {
        return $person->isManager();
    }

    public function update(Person $person): bool
    {
        return $person->isManager();
    }

    public function cancel(Person $person): bool
    {
        return $person->isManager();
    }

    public function seeInternalNote(Person $person): bool
    {
        return $person->isManager();
    }

    public function upload(Person $person): bool
    {
        return in_array($person->role, [Role::Manager, Role::Designer], true);
    }
}
