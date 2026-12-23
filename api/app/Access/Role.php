<?php

declare(strict_types=1);

namespace App\Access;

enum Role: string
{
    case Manager = 'manager';
    case Designer = 'designer';
    case Worker = 'worker';

    /** A manager can do the work of every team, the others only of their own. */
    public function worksFor(Team $team): bool
    {
        return match ($this) {
            self::Manager => true,
            self::Designer => $team === Team::Design,
            self::Worker => $team === Team::Shop,
        };
    }
}
