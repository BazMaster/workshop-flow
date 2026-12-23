<?php

declare(strict_types=1);

use App\Scheduling\CircularDependency;
use App\Scheduling\Day;
use App\Scheduling\Scheduler;
use App\Scheduling\StagePlan;
use App\Scheduling\WorkCalendar;

/*
 * March 2026: Monday 2, Friday 6, Monday 9, Friday 13.
 */

/**
 * @param  list<StagePlan>  $stages
 * @param  list<string>  $holidays
 * @return array<int|string, string> "start..finish" by stage, plus the finish of the order
 */
function datesOf(array $stages, string $today = '2026-03-02', string $orderStart = '2026-03-02', array $holidays = []): array
{
    $calendar = new WorkCalendar(array_map(Day::of(...), $holidays));
    $schedule = (new Scheduler($calendar))->calculate(Day::of($orderStart), Day::of($today), $stages);

    return [
        ...array_map(fn ($dates) => $dates->start->toString().'..'.$dates->finish->toString(), $schedule->stages),
        'order' => $schedule->finish->toString(),
    ];
}

/** The order from the example in docs/domain.md. */
function exampleOrder(bool $started = false, int $cuttingDelay = 0): array
{
    $day = fn (string $value) => $started ? Day::of($value) : null;

    return [
        // Listed in the wrong order on purpose: the calculation must not depend on it.
        new StagePlan('assembly', 'Assembly', 1, ['painting', 'lettering']),
        new StagePlan('painting', 'Painting', 2, ['cutting']),
        new StagePlan('lettering', 'Sign lettering', 3, ['drawing'], startedOn: $day('2026-03-04')),
        new StagePlan('cutting', 'Cutting', 2, ['drawing'], delayDays: $cuttingDelay, startedOn: $day('2026-03-04')),
        new StagePlan('drawing', 'Drawing', 2, startedOn: $day('2026-03-02'), finishedOn: $day('2026-03-03')),
    ];
}

test('the plan from the documentation', function () {
    expect(datesOf(exampleOrder()))->toEqualCanonicalizing([
        'drawing' => '2026-03-02..2026-03-03',
        'cutting' => '2026-03-04..2026-03-05',
        'lettering' => '2026-03-04..2026-03-06',
        'painting' => '2026-03-06..2026-03-09',
        'assembly' => '2026-03-10..2026-03-10',
        'order' => '2026-03-10',
    ]);
});

test('a delay moves only the stages that depend on it', function () {
    $dates = datesOf(exampleOrder(started: true, cuttingDelay: 2), today: '2026-03-04');

    expect($dates['cutting'])->toBe('2026-03-04..2026-03-09')
        ->and($dates['painting'])->toBe('2026-03-10..2026-03-11')
        ->and($dates['assembly'])->toBe('2026-03-12..2026-03-12')
        ->and($dates['order'])->toBe('2026-03-12')
        ->and($dates['drawing'])->toBe('2026-03-02..2026-03-03')
        ->and($dates['lettering'])->toBe('2026-03-04..2026-03-06');
});

test('a short delay is absorbed when another branch is longer', function () {
    $stages = [
        new StagePlan('long', 'Long', 5, startedOn: Day::of('2026-03-02')),
        new StagePlan('short', 'Short', 1, delayDays: 3, startedOn: Day::of('2026-03-02')),
        new StagePlan('end', 'End', 1, ['long', 'short']),
    ];

    expect(datesOf($stages)['end'])->toBe('2026-03-09..2026-03-09');
});

test('weekends and holidays are skipped', function () {
    $stages = [new StagePlan('a', 'A', 2), new StagePlan('b', 'B', 1, ['a'])];

    expect(datesOf($stages, today: '2026-03-05', holidays: ['2026-03-06']))->toMatchArray([
        'a' => '2026-03-05..2026-03-09',
        'b' => '2026-03-10..2026-03-10',
    ]);
});

test('work planned for a closed day moves to the next working day', function (array $limits, string $orderStart) {
    $stage = new StagePlan('a', 'A', 1, ...$limits);

    expect(datesOf([$stage], orderStart: $orderStart)['a'])->toBe('2026-03-09..2026-03-09');
})->with([
    'order start on Saturday' => [[], '2026-03-07'],
    'not before Sunday' => [['notBefore' => Day::of('2026-03-08')], '2026-03-02'],
    'on hold until Saturday' => [['holdUntil' => Day::of('2026-03-07')], '2026-03-02'],
]);

test('the later of "not before" and hold wins', function () {
    $stage = new StagePlan('a', 'A', 1, notBefore: Day::of('2026-03-04'), holdUntil: Day::of('2026-03-10'));

    expect(datesOf([$stage])['a'])->toBe('2026-03-10..2026-03-10');
});

test('a stage that nobody starts moves with today', function () {
    expect(datesOf([new StagePlan('a', 'A', 2)], today: '2026-03-10')['a'])->toBe('2026-03-10..2026-03-11');
});

test('a stage that nobody finishes ends today at the earliest', function () {
    $stages = [
        new StagePlan('a', 'A', 1, startedOn: Day::of('2026-03-02')),
        new StagePlan('b', 'B', 1, ['a']),
    ];

    expect(datesOf($stages, today: '2026-03-05'))->toMatchArray([
        'a' => '2026-03-02..2026-03-05',
        'b' => '2026-03-06..2026-03-06',
    ]);
    // Seen on Saturday, it can finish on Monday.
    expect(datesOf($stages, today: '2026-03-07')['a'])->toBe('2026-03-02..2026-03-09');
});

test('a stage held before its start is not counted as late twice', function () {
    // The steel comes on Friday. Before that day the forecast stays the same, whoever looks at it.
    $stages = [new StagePlan('a', 'A', 2, holdUntil: Day::of('2026-03-06'))];

    expect(datesOf($stages, today: '2026-03-04')['a'])->toBe('2026-03-06..2026-03-09')
        ->and(datesOf($stages, today: '2026-03-05')['a'])->toBe('2026-03-06..2026-03-09');
});

test('finishing early pulls the next stage forward', function () {
    $stages = [
        new StagePlan('a', 'A', 5, startedOn: Day::of('2026-03-02'), finishedOn: Day::of('2026-03-03')),
        new StagePlan('b', 'B', 1, ['a']),
    ];

    expect(datesOf($stages, today: '2026-03-03')['b'])->toBe('2026-03-04..2026-03-04');
});

test('work done on a weekend', function () {
    $started = new StagePlan('a', 'A', 2, startedOn: Day::of('2026-03-07'));
    $finished = new StagePlan('a', 'A', 2, startedOn: Day::of('2026-03-06'), finishedOn: Day::of('2026-03-07'));
    $next = new StagePlan('b', 'B', 1, ['a']);

    expect(datesOf([$started], today: '2026-03-07')['a'])->toBe('2026-03-07..2026-03-10')
        ->and(datesOf([$finished, $next], today: '2026-03-07'))->toMatchArray([
            'a' => '2026-03-06..2026-03-07',
            'b' => '2026-03-09..2026-03-09',
        ]);
});

test('a circle is refused and named in the order of work', function () {
    $stages = [
        new StagePlan('drawing', 'Drawing', 1),
        new StagePlan('cutting', 'Cutting', 1, ['drawing', 'assembly']),
        new StagePlan('painting', 'Painting', 1, ['cutting']),
        new StagePlan('assembly', 'Assembly', 1, ['painting']),
    ];

    expect(fn () => datesOf($stages))->toThrow(
        CircularDependency::class,
        'These stages wait for each other: Cutting → Painting → Assembly → Cutting.',
    );
});

test('a stage cannot wait for itself', function () {
    expect(fn () => datesOf([new StagePlan('a', 'A', 1, ['a'])]))->toThrow(CircularDependency::class, 'A → A');
});

test('two paths to the same stage are not a circle', function () {
    $stages = [
        new StagePlan('a', 'A', 1),
        new StagePlan('b', 'B', 1, ['a']),
        new StagePlan('c', 'C', 1, ['a']),
        new StagePlan('d', 'D', 1, ['b', 'c']),
    ];

    expect(datesOf($stages)['d'])->toBe('2026-03-04..2026-03-04');
});

test('wrong input is refused', function () {
    expect(fn () => datesOf([]))->toThrow(InvalidArgumentException::class)
        ->and(fn () => datesOf([new StagePlan('a', 'A', 1, ['missing'])]))->toThrow(InvalidArgumentException::class);
});
