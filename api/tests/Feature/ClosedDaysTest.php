<?php

declare(strict_types=1);

use App\Workshop\CalendarChanged;
use App\Workshop\ClosedDays;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;

function closeDays(string $from, ?string $to = null, ?string $name = null): TestResponse
{
    return test()->actingAs(manager())->postJson('/api/closed-days', ['from' => $from, 'to' => $to ?? $from, 'name' => $name]);
}

test('a closed day moves the dates of an order, and opening it moves them back', function () {
    $order = createOrder();
    $finish = fn () => $this->getJson("/api/orders/{$order->id}")->json('data.forecast.finish');
    expect($finish())->toBe('2026-03-10');

    closeDays('2026-03-04', name: 'Stocktaking')->assertCreated()
        ->assertJsonPath('data.days', [['day' => '2026-03-04', 'name' => 'Stocktaking']]);
    expect($finish())->toBe('2026-03-11')
        ->and($this->getJson('/api/session')->json('workshop.holidays'))->toBe(['2026-03-04'])
        // The plan of the order was not touched, so an open form does not get a conflict.
        ->and($order->fresh()->version)->toBe(1);

    $this->deleteJson('/api/closed-days/2026-03-04')->assertOk()->assertJsonPath('data.days', []);
    expect($finish())->toBe('2026-03-10');
});

test('a range closes its working days only, and days that are closed already stay as they are', function () {
    closeDays('2026-03-06', name: 'Repair')->assertCreated();

    $data = closeDays('2026-03-05', '2026-03-10', 'Break')->assertCreated()->json('data');

    expect(array_column($data['days'], 'name', 'day'))->toBe([
        '2026-03-05' => 'Break', '2026-03-06' => 'Repair', '2026-03-09' => 'Break', '2026-03-10' => 'Break',
    ])->and($data['changes'][0]['days'])->toBe(['2026-03-05', '2026-03-09', '2026-03-10']);
});

test('wrong days are refused', function (string $from, string $to, string $field) {
    closeDays('2026-03-04')->assertCreated();

    closeDays($from, $to)->assertJsonValidationErrors($field);
    expect(DB::table('closed_days')->count())->toBe(1)->and(DB::table('closed_day_changes')->count())->toBe(1);
})->with([
    'closed already' => ['2026-03-04', '2026-03-04', 'from'],
    'a weekend' => ['2026-03-07', '2026-03-08', 'from'],
    'the last day is first' => ['2026-03-10', '2026-03-09', 'to'],
    'too many days' => ['2026-03-09', '2026-05-10', 'to'],
    'a day that does not exist' => ['2026-02-31', '2026-03-09', 'from'],
    'a wrong year' => ['2062-03-09', '2062-03-09', 'from'],
]);

test('a day that is open cannot be opened again', function () {
    $this->actingAs(manager());

    $this->deleteJson('/api/closed-days/2026-03-04')->assertNotFound();
    $this->deleteJson('/api/closed-days/2026-02-31')->assertNotFound();
    $this->deleteJson('/api/closed-days/0000-01-01')->assertNotFound();
});

test('everybody sees who closed and opened which days', function () {
    closeDays('2026-03-04', '2026-03-05', 'Break')->assertCreated();
    $this->travelTo('2026-03-03 09:30:00');
    $this->deleteJson('/api/closed-days/2026-03-05')->assertOk();

    $data = $this->actingAs(worker())->getJson('/api/closed-days')->assertOk()->json('data');

    expect($data['can'])->toBe(['edit' => false])
        ->and($data['changes'])->toHaveCount(2)
        ->and($data['changes'][0])->toMatchArray([
            'action' => 'opened', 'actor' => 'Manager', 'days' => ['2026-03-05'], 'name' => 'Break', 'createdAt' => '2026-03-03T09:30:00Z',
        ])
        ->and($data['changes'][1])->toMatchArray(['action' => 'closed', 'days' => ['2026-03-04', '2026-03-05']]);
});

test('the database refuses to change or delete the list of changes', function (string $sql) {
    closeDays('2026-03-04')->assertCreated();

    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'History cannot be changed or deleted');
})->with(["UPDATE closed_day_changes SET name = 'x'", 'DELETE FROM closed_day_changes']);

test('open browsers are told that the calendar changed', function () {
    closeDays('2026-03-04')->assertCreated();
    $this->deleteJson('/api/closed-days/2026-03-04')->assertOk();

    Event::assertDispatchedTimes(CalendarChanged::class, 2);
    Event::assertDispatched(CalendarChanged::class, fn (CalendarChanged $event) => $event->broadcastOn()->name === 'private-board'
        && $event->broadcastAs() === 'calendar.changed'
        && $event->broadcastWith() === []);
    expect(CalendarChanged::class)->toImplement(ShouldDispatchAfterCommit::class)->toImplement(ShouldRescue::class);
});

test('a board of many orders reads the closed days once', function () {
    closeDays('2026-03-04')->assertCreated();
    createOrder();
    createOrder();
    app(ClosedDays::class)->forget();
    DB::enableQueryLog();

    $this->getJson('/api/orders')->assertOk()->assertJsonCount(2, 'data');

    expect(array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], 'closed_days')))->toHaveCount(1);
});

/** Runs the update from v0.1 again, with these days in the settings file. */
function updateWithHolidays(array $holidays): void
{
    Schema::drop('closed_day_changes');
    Schema::drop('closed_days');
    config(['workshop.holidays' => $holidays]);
    (require database_path('migrations/2026_12_24_000001_create_closed_days.php'))->up();
    app(ClosedDays::class)->forget();
}

test('days from the settings of v0.1 are kept', function () {
    updateWithHolidays(['2026-03-05', '2026-03-03', '2026-03-05']);

    expect($this->getJson('/api/session')->json('workshop.holidays'))->toBe(['2026-03-03', '2026-03-05'])
        ->and(createOrder()->stages()->firstOrFail()->baseline_finish->toString())->toBe('2026-03-04')
        ->and($this->getJson('/api/closed-days')->json('data.changes.0'))->toMatchArray([
            'action' => 'closed', 'actor' => null, 'days' => ['2026-03-03', '2026-03-05'],
        ]);
});

test('an update without days in the settings starts with an empty list', function () {
    updateWithHolidays([]);

    expect(DB::table('closed_days')->count())->toBe(0)->and(DB::table('closed_day_changes')->count())->toBe(0);
});

test('a wrong day in the settings stops the update and is explained', function (string $wrong) {
    expect(fn () => updateWithHolidays(['2026-12-25', $wrong]))
        ->toThrow(RuntimeException::class, 'Wrong day in WORKSHOP_HOLIDAYS in the .env file: "'.$wrong.'". Write each day as YYYY-MM-DD');
    expect(Schema::hasTable('closed_days'))->toBeFalse();
})->with(['25.12.2026', '2026-02-31', 'Christmas']);
