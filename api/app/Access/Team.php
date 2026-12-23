<?php

declare(strict_types=1);

namespace App\Access;

/** Who does the work of a stage. */
enum Team: string
{
    case Office = 'office';
    case Design = 'design';
    case Shop = 'shop';
}
