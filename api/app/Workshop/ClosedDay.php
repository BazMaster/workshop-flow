<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Orders\AsDay;
use App\Scheduling\Day;
use Illuminate\Database\Eloquent\Model;

/**
 * One day when the workshop does not work, besides Saturdays and Sundays.
 *
 * @property int $id
 * @property Day $day
 * @property string|null $name
 */
class ClosedDay extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['day' => AsDay::class];
    }
}
