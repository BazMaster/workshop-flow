<?php

declare(strict_types=1);

namespace App\Scheduling;

use DomainException;

final class CircularDependency extends DomainException
{
    /**
     * @param  list<string>  $names  the circle; the first stage is repeated at the end
     */
    public function __construct(public readonly array $names)
    {
        parent::__construct('These stages wait for each other: '.implode(' → ', $names).'.');
    }
}
