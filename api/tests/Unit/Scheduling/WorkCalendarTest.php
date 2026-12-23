<?php

declare(strict_types=1);

use App\Scheduling\Day;
use App\Scheduling\WorkCalendar;

test('working days between two days', function (string $from, string $to, int $days) {
    $calendar = new WorkCalendar([Day::of('2026-03-11')]);

    expect($calendar->workingDaysBetween(Day::of($from), Day::of($to)))->toBe($days);
})->with([
    'same day' => ['2026-03-02', '2026-03-02', 0],
    'next day' => ['2026-03-02', '2026-03-03', 1],
    'over a weekend' => ['2026-03-06', '2026-03-09', 1],
    'over a holiday' => ['2026-03-10', '2026-03-12', 1],
    'back in time' => ['2026-03-09', '2026-03-05', -2],
]);

test('lateness against the promised day', function (string $finish, int $late) {
    expect((new WorkCalendar)->daysLate(Day::of('2026-03-06'), Day::of($finish)))->toBe($late);
})->with([
    'earlier' => ['2026-03-05', 0],
    'on the day' => ['2026-03-06', 0],
    'on Saturday after it' => ['2026-03-07', 1],
    'on Monday' => ['2026-03-09', 1],
    'on Tuesday' => ['2026-03-10', 2],
]);

test('a day must exist', function (string $value) {
    expect(fn () => Day::of($value))->toThrow(InvalidArgumentException::class);
})->with(['2026-02-31', '2026-3-1', 'tomorrow', '']);

test('days pass over the end of a month and a leap day', function () {
    expect(Day::of('2028-02-28')->plus(1)->toString())->toBe('2028-02-29')
        ->and(Day::of('2026-12-31')->plus(1)->toString())->toBe('2027-01-01');
});
