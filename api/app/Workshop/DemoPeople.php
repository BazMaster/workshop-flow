<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Access\Person;
use App\Access\Role;
use Illuminate\Support\Str;

/**
 * One invented person for each role.
 */
final class DemoPeople
{
    private const array NAMES = [
        'manager' => 'Nora Alder',
        'designer' => 'Milo Finch',
        'worker' => 'Tess Rowan',
    ];

    public static function email(Role $role): string
    {
        return "{$role->value}@demo.test";
    }

    public static function create(Role $role): Person
    {
        return Person::query()->create([
            'name' => self::NAMES[$role->value],
            'email' => self::email($role),
            'role' => $role,
            // Nobody knows this password: demo people can sign in only with the demo button.
            'password' => Str::random(40),
        ]);
    }
}
