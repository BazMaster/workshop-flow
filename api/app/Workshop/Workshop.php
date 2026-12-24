<?php

declare(strict_types=1);

namespace App\Workshop;

use App\Scheduling\Day;
use App\Scheduling\WorkCalendar;
use Illuminate\Support\Facades\Date;

/**
 * Settings of this workshop, and the only place that asks the clock which day it is.
 */
final readonly class Workshop
{
    public function name(): string
    {
        return config()->string('workshop.name');
    }

    public function isDemo(): bool
    {
        return config()->boolean('workshop.demo');
    }

    public function today(): Day
    {
        return Day::of(Date::now(config()->string('workshop.timezone'))->format('Y-m-d'));
    }

    /** @return list<Day> */
    public function holidays(): array
    {
        /** @var list<string> $holidays */
        $holidays = config()->array('workshop.holidays');

        return array_map(Day::of(...), $holidays);
    }

    /**
     * Validation rules for a day that somebody typed. A wrong year, such as 2062, would stretch the board for everybody.
     *
     * @param  list<string>  $known  days that are already saved; an old order must stay editable
     * @return list<string>
     */
    public function dayRules(array $known = []): array
    {
        $threeYears = 3 * 366;

        return [
            'bail',
            'string',
            'date_format:Y-m-d',
            'after_or_equal:'.min([$this->today()->plus(-$threeYears)->toString(), ...$known]),
            'before_or_equal:'.max([$this->today()->plus($threeYears)->toString(), ...$known]),
        ];
    }

    public function calendar(): WorkCalendar
    {
        return new WorkCalendar($this->holidays());
    }
}
