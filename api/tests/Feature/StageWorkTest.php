<?php

declare(strict_types=1);

test('the documented example: a delay moves the dependent stages', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    $this->travelTo('2026-03-03 15:00:00');
    act($order, 'Drawing', 'finish')->assertOk();
    $this->travelTo('2026-03-04 08:00:00');
    act($order, 'Cutting', 'start')->assertOk();
    act($order, 'Sign lettering', 'start')->assertOk();

    $data = act($order, 'Cutting', 'delay', ['days' => 2, 'reason' => 'The blade broke'])->assertOk()->json('data');

    expect($data['forecast'])->toBe(['finish' => '2026-03-12', 'lateDays' => 1])
        ->and(array_column($data['stages'], 'finish', 'name'))->toBe([
            'Drawing' => '2026-03-03',
            'Cutting' => '2026-03-09',
            'Sign lettering' => '2026-03-06',
            'Painting' => '2026-03-11',
            'Assembly' => '2026-03-12',
        ])
        ->and(array_column($data['stages'], 'movedDays', 'name'))->toMatchArray(['Cutting' => 2, 'Sign lettering' => 0, 'Assembly' => 2]);

    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0'))->toMatchArray([
        'action' => 'stage.delayed',
        'stage' => 'Cutting',
        'reason' => 'The blade broke',
        'forecastBefore' => '2026-03-10',
        'forecastAfter' => '2026-03-12',
        'changes' => [['field' => 'delayDays', 'stage' => 'Cutting', 'from' => 0, 'to' => 2, 'hidden' => false]],
    ]);
});

test('a stage waits for the stages before it', function () {
    $order = createOrder();

    act($order, 'Cutting', 'start')->assertJsonValidationErrors(['stage' => 'Cutting cannot start: Drawing is not done yet.']);
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Cutting', 'start')->assertJsonValidationErrors('stage');
    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();
});

test('steps cannot be repeated or skipped', function () {
    $order = createOrder();

    act($order, 'Drawing', 'finish')->assertJsonValidationErrors('stage');
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'start')->assertJsonValidationErrors('stage');
});

test('a delay is only for work in progress', function () {
    $order = createOrder();
    act($order, 'Drawing', 'delay', ['days' => 1, 'reason' => 'x'])->assertJsonValidationErrors('stage');
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'delay', ['days' => 1])->assertJsonValidationErrors('reason');
    act($order, 'Drawing', 'delay', ['days' => 61, 'reason' => 'x'])->assertJsonValidationErrors('days');
    act($order, 'Drawing', 'delay', ['days' => 2, 'reason' => 'x'])->assertOk();

    // A correction replaces the number.
    act($order, 'Drawing', 'delay', ['days' => 3, 'reason' => 'x'])->assertOk()->assertJsonPath('data.stages.0.delayDays', 3);
    act($order, 'Drawing', 'delay', ['days' => 0])->assertOk()
        ->assertJsonPath('data.stages.0.delayDays', 0)
        ->assertJsonPath('data.stages.0.delayReason', null);

    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Drawing', 'delay', ['days' => 1, 'reason' => 'x'])->assertJsonValidationErrors('stage');
});

test('a hold moves the start and is removed by null', function () {
    $order = createOrder();
    act($order, 'Drawing', 'hold', ['until' => '2026-03-05'])->assertJsonValidationErrors('reason');
    act($order, 'Drawing', 'hold', ['until' => '2026-03-01', 'reason' => 'x'])->assertJsonValidationErrors('stage');
    act($order, 'Drawing', 'hold', ['reason' => 'x'])->assertJsonValidationErrors('until');

    act($order, 'Drawing', 'hold', ['until' => '2026-03-05', 'reason' => 'No measurements'])->assertOk()
        ->assertJsonPath('data.stages.0.start', '2026-03-05')
        ->assertJsonPath('data.stages.0.holdReason', 'No measurements');
    act($order, 'Drawing', 'hold', ['until' => null])->assertOk()
        ->assertJsonPath('data.stages.0.start', '2026-03-02')
        ->assertJsonPath('data.stages.0.holdReason', null);

    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'hold', ['until' => '2026-03-05', 'reason' => 'x'])->assertJsonValidationErrors('stage');
});

test('repeating the same delay does not fill the history', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'delay', ['days' => 1, 'reason' => 'x'])->assertJsonPath('data.version', 3);
    act($order, 'Drawing', 'delay', ['days' => 1, 'reason' => 'x'])->assertJsonPath('data.version', 3);
});

test('a wrong tap is undone one step at a time', function () {
    $order = createOrder();
    act($order, 'Drawing', 'step-back', ['reason' => 'x'])->assertJsonValidationErrors('stage');
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'delay', ['days' => 2, 'reason' => 'x'])->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();

    act($order, 'Drawing', 'step-back', ['reason' => 'x'])
        ->assertJsonValidationErrors(['stage' => 'Cutting has already started after Drawing. Move it back first.']);
    act($order, 'Cutting', 'step-back', ['reason' => 'Wrong order'])->assertOk();
    act($order, 'Drawing', 'step-back', ['reason' => 'x'])->assertJsonPath('data.stages.0.status', 'in_progress');
    act($order, 'Drawing', 'step-back', ['reason' => 'x'])
        ->assertJsonPath('data.stages.0.status', 'todo')
        ->assertJsonPath('data.stages.0.delayDays', 0);
});

test('holidays from the configuration are skipped', function () {
    config(['workshop.holidays' => ['2026-03-03']]);

    expect(createOrder()->stages()->firstOrFail()->baseline_finish->toString())->toBe('2026-03-04');
});
