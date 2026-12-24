<?php

declare(strict_types=1);

use App\Orders\Order;
use Illuminate\Testing\TestResponse;

/** Monday to Wednesday: Drawing is done on Tuesday, Cutting has started on Wednesday. Today is Thursday 5 March. */
function runningOrder(): Order
{
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    test()->travelTo('2026-03-03 15:00:00');
    act($order, 'Drawing', 'finish')->assertOk();
    test()->travelTo('2026-03-04 08:00:00');
    act($order, 'Cutting', 'start')->assertOk();
    test()->travelTo('2026-03-05 08:00:00');

    return $order;
}

function correct(Order $order, string $stage, ?string $startedOn, ?string $finishedOn, ?string $reason = 'Forgot to tap'): TestResponse
{
    return act($order, $stage, 'dates', ['startedOn' => $startedOn, 'finishedOn' => $finishedOn, 'reason' => $reason]);
}

test('a corrected start moves the forecast and stays in the history', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    $this->travelTo('2026-03-05 08:00:00');
    act($order, 'Cutting', 'start')->assertOk()->assertJsonPath('data.forecast.finish', '2026-03-11');

    // The saw really started on Tuesday, so the two days of work end today.
    $data = correct($order, 'Cutting', '2026-03-03', null)->assertOk()->json('data');

    expect($data['forecast'])->toBe(['finish' => '2026-03-10', 'lateDays' => 0])
        ->and(array_column($data['stages'], 'start', 'name'))->toMatchArray(['Cutting' => '2026-03-03', 'Painting' => '2026-03-06'])
        ->and($this->getJson("/api/orders/{$order->id}/history")->json('data.0'))->toMatchArray([
            'action' => 'stage.dates_corrected',
            'actor' => ['name' => 'Manager', 'role' => 'manager'],
            'stage' => 'Cutting',
            'reason' => 'Forgot to tap',
            'forecastBefore' => '2026-03-11',
            'forecastAfter' => '2026-03-10',
            'changes' => [['field' => 'startedOn', 'stage' => 'Cutting', 'from' => '2026-03-05', 'to' => '2026-03-03', 'hidden' => false]],
        ]);
});

test('both days of a done stage can be corrected, and the next stages follow', function () {
    $order = createOrder();
    $this->travelTo('2026-03-05 08:00:00');
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk()->assertJsonPath('data.stages.1.start', '2026-03-06');

    $data = correct($order, 'Drawing', '2026-03-02', '2026-03-03')->assertOk()->json('data');

    expect($data['stages'][0])->toMatchArray(['start' => '2026-03-02', 'finish' => '2026-03-03', 'status' => 'done', 'movedDays' => 0])
        ->and($data['stages'][1]['start'])->toBe('2026-03-05')
        ->and(array_column($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes'), 'to', 'field'))
        ->toBe(['startedOn' => '2026-03-02', 'finishedOn' => '2026-03-03']);
});

test('impossible days are refused and nothing changes', function (string $stage, ?string $start, ?string $finish, string $field, string $message) {
    $order = runningOrder();
    $version = $order->fresh()->version;

    correct($order, $stage, $start, $finish)->assertJsonValidationErrors([$field => $message]);

    expect($order->fresh()->version)->toBe($version)
        ->and(stage($order, 'Drawing')->finished_on->toString())->toBe('2026-03-03')
        ->and(stage($order, 'Cutting')->started_on->toString())->toBe('2026-03-04');
})->with([
    'a start in the future' => ['Cutting', '2026-03-06', null, 'startedOn', 'The start is in the future.'],
    'a finish in the future' => ['Drawing', '2026-03-02', '2026-03-06', 'finishedOn', 'The finish is in the future.'],
    'a finish before the start' => ['Drawing', '2026-03-03', '2026-03-02', 'finishedOn', 'The finish is before the start.'],
    'a start before the stage before it is finished' => ['Cutting', '2026-03-02', null, 'startedOn', 'If that day is wrong, correct Drawing first.'],
    'a finish after the next stage started' => ['Drawing', '2026-03-02', '2026-03-05', 'finishedOn', 'Correct Cutting first.'],
    'a finish of work in progress' => ['Cutting', '2026-03-04', '2026-03-05', 'finishedOn', 'Cutting is still in progress.'],
    'done work without a finish' => ['Drawing', '2026-03-02', null, 'finishedOn', 'Drawing is done, so it needs a finish day.'],
    'a stage that has not started' => ['Painting', '2026-03-04', null, 'stage', 'Painting has not started.'],
    'no start' => ['Cutting', null, null, 'startedOn', 'required'],
    'a day that does not exist' => ['Cutting', '2026-02-31', null, 'startedOn', 'match the format'],
    'a wrong year' => ['Cutting', '2006-03-04', null, 'startedOn', 'after or equal'],
]);

test('stages may meet on one day, and a real day may be a closed day', function () {
    $order = runningOrder();

    correct($order, 'Cutting', '2026-03-03', null)->assertOk();
    // Sunday.
    correct($order, 'Drawing', '2026-03-01', '2026-03-03')->assertOk()->assertJsonPath('data.stages.0.start', '2026-03-01');
});

test('a correction needs a reason, and the same days are not a change', function () {
    $order = runningOrder();
    $version = $order->fresh()->version;

    correct($order, 'Cutting', '2026-03-03', null, null)->assertJsonValidationErrors('reason');
    correct($order, 'Cutting', '2026-03-04', null)->assertOk()->assertJsonPath('data.version', $version);
});

test('a completed order can be corrected, a cancelled one cannot', function () {
    $order = createOrder(['stages' => [['key' => 'a', 'name' => 'Delivery', 'team' => 'shop', 'durationDays' => 1, 'dependsOn' => []]]]);
    $this->travelTo('2026-03-12 08:00:00');
    act($order, 'Delivery', 'start')->assertOk();
    act($order, 'Delivery', 'finish')->assertJsonPath('data.forecast.lateDays', 1);

    correct($order, 'Delivery', '2026-03-11', '2026-03-11')->assertOk()
        ->assertJsonPath('data.state', 'completed')
        ->assertJsonPath('data.forecast', ['finish' => '2026-03-11', 'lateDays' => 0]);

    $cancelled = createOrder();
    act($cancelled, 'Drawing', 'start')->assertOk();
    $this->postJson("/api/orders/{$cancelled->id}/cancel", ['version' => 2, 'reason' => 'x'])->assertOk()
        ->assertJsonPath('data.stages.0.can.correctDates', false);
    correct($cancelled, 'Drawing', '2026-03-11', null)->assertJsonValidationErrors(['stage' => 'cancelled']);
});
