<?php

declare(strict_types=1);

namespace App\Materials;

/** Calculated from the dates and today, never saved. */
enum MaterialState: string
{
    case NoDate = 'no_date';
    case Expected = 'expected';
    case Late = 'late';
    case Arrived = 'arrived';
}
