<?php

declare(strict_types=1);

use App\Orders\Order;
use App\Scheduling\Day;

test('a new order gets calculated dates and a baseline', function () {
    $data = $this->actingAs(manager())->postJson('/api/orders', planInput())->assertCreated()->json('data');

    expect($data)->toMatchArray([
        'number' => 'WF-'.(1000 + $data['id']),
        'state' => 'active',
        'version' => 1,
        'forecast' => ['finish' => '2026-03-10', 'lateDays' => 0],
    ])->and(array_column($data['stages'], 'finish', 'name'))->toBe([
        'Drawing' => '2026-03-03',
        'Cutting' => '2026-03-05',
        'Sign lettering' => '2026-03-06',
        'Painting' => '2026-03-09',
        'Assembly' => '2026-03-10',
    ])->and(array_column($data['stages'], 'baselineFinish'))->toBe(array_column($data['stages'], 'finish'));
});

test('a circle is refused and nothing is saved', function () {
    $plan = planInput();
    $plan['stages'][1]['dependsOn'] = ['assembly'];

    $this->actingAs(manager())->postJson('/api/orders', $plan)
        ->assertJsonValidationErrors(['stages' => 'These stages wait for each other: Cutting → Painting → Assembly → Cutting.']);
    expect(Order::query()->count())->toBe(0);
});

test('a circle is also refused when an order is changed', function () {
    $order = createOrder();
    $plan = planOf($order);
    $plan['stages'][0]['dependsOn'] = [$plan['stages'][4]['key']];

    $this->putJson("/api/orders/{$order->id}", $plan)->assertJsonValidationErrors('stages');
    expect($order->fresh()->version)->toBe(1);
});

test('wrong input is refused', function (Closure $break, string $field) {
    $plan = planInput();
    $break($plan);

    $this->actingAs(manager())->postJson('/api/orders', $plan)->assertJsonValidationErrors($field);
})->with([
    'no title' => [fn (array &$plan) => $plan['title'] = ' ', 'title'],
    'due before start' => [fn (array &$plan) => $plan['dueDate'] = '2026-03-01', 'dueDate'],
    'impossible day' => [fn (array &$plan) => $plan['dueDate'] = '2026-02-31', 'dueDate'],
    'wrong year' => [fn (array &$plan) => $plan['dueDate'] = '2062-03-11', 'dueDate'],
    'no stages' => [fn (array &$plan) => $plan['stages'] = [], 'stages'],
    'zero days' => [fn (array &$plan) => $plan['stages'][0]['durationDays'] = 0, 'stages.0.durationDays'],
    'unknown team' => [fn (array &$plan) => $plan['stages'][0]['team'] = 'sales', 'stages.0.team'],
    'same key twice' => [fn (array &$plan) => $plan['stages'][1]['key'] = 'drawing', 'stages.1.key'],
    'unknown dependency' => [fn (array &$plan) => $plan['stages'][1]['dependsOn'] = ['nothing'], 'stages.1.dependsOn'],
    'a stage that is not a list' => [fn (array &$plan) => $plan['stages'] = ['text'], 'stages.0'],
]);

test('a stage of another order cannot be taken', function () {
    $other = createOrder();
    $order = createOrder();
    $plan = planOf($order);
    $plan['stages'][] = ['key' => (string) stage($other, 'Drawing')->id, 'name' => 'Mine now', 'team' => 'shop', 'durationDays' => 1, 'dependsOn' => []];

    $this->putJson("/api/orders/{$order->id}", $plan)->assertUnprocessable();
    expect(stage($other, 'Drawing')->order_id)->toBe($other->id);
});

test('changing the plan: add, remove, rename, reorder', function () {
    $order = createOrder();
    $plan = planOf($order);
    [$drawing, $cutting, $lettering, $painting, $assembly] = $plan['stages'];
    $assembly['dependsOn'] = [$painting['key'], 'new-1'];
    $painting['name'] = 'Oiling';
    $plan['stages'] = [$drawing, $cutting, $painting, ['key' => 'new-1', 'name' => 'Polishing', 'team' => 'shop', 'durationDays' => 1, 'notBefore' => null, 'dependsOn' => [$painting['key']]], $assembly];

    $data = $this->putJson("/api/orders/{$order->id}", $plan)->assertOk()->json('data');

    expect(array_column($data['stages'], 'name'))->toBe(['Drawing', 'Cutting', 'Oiling', 'Polishing', 'Assembly'])
        ->and($data['version'])->toBe(2)
        ->and($data['forecast']['finish'])->toBe('2026-03-11')
        // The baseline of an old stage stays, a new stage gets its own.
        ->and($data['stages'][4]['baselineFinish'])->toBe('2026-03-10')
        ->and($data['stages'][4]['movedDays'])->toBe(1)
        ->and($data['stages'][3]['baselineFinish'])->toBe('2026-03-10');

    $changes = $this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes');
    expect(collect($changes)->map(fn (array $change) => [$change['field'], $change['stage'], $change['from'], $change['to']])->all())->toBe([
        ['stage', 'Sign lettering', 'Sign lettering', null],
        ['name', 'Painting', 'Painting', 'Oiling'],
        ['stage', 'Polishing', null, 'Polishing'],
        ['dependsOn', 'Assembly', 'Sign lettering, Painting', 'Oiling, Polishing'],
    ]);
});

test('moving a stage in the list is recorded', function () {
    $order = createOrder();
    $plan = planOf($order);
    [$plan['stages'][1], $plan['stages'][2]] = [$plan['stages'][2], $plan['stages'][1]];

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk();

    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes'))->toHaveCount(1)
        ->sequence(fn ($change) => $change->field->toBe('stageOrder'));
});

test('saving without a change does not make a new version', function () {
    $order = createOrder();

    $this->putJson("/api/orders/{$order->id}", planOf($order))->assertOk()->assertJsonPath('data.version', 1);
    expect($this->getJson("/api/orders/{$order->id}/history")->json('data'))->toHaveCount(1);
});

test('work that has started is locked in the plan', function (Closure $change, ?string $error) {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();
    $plan = planOf($order);
    $change($plan);

    $answer = $this->putJson("/api/orders/{$order->id}", $plan);

    $error === null ? $answer->assertOk() : $answer->assertJsonValidationErrors($error);
})->with([
    'rename a done stage' => [fn (array &$plan) => $plan['stages'][0]['name'] = 'X', 'stages.0.name'],
    'more days for a done stage' => [fn (array &$plan) => $plan['stages'][0]['durationDays'] = 9, 'stages.0.name'],
    'rename a stage in progress' => [fn (array &$plan) => $plan['stages'][1]['name'] = 'X', 'stages.1.name'],
    'new dependency for a stage in progress' => [fn (array &$plan) => $plan['stages'][1]['dependsOn'][] = $plan['stages'][2]['key'], 'stages.1.name'],
    'more days for a stage in progress' => [fn (array &$plan) => $plan['stages'][1]['durationDays'] = 4, null],
    'remove a stage in progress' => [function (array &$plan) {
        $plan['stages'][3]['dependsOn'] = [];
        array_splice($plan['stages'], 1, 1);
    }, 'stages'],
    'remove a stage that others wait for' => [fn (array &$plan) => array_splice($plan['stages'], 3, 1), 'stages.3.dependsOn'],
    'rename a stage that is to do' => [fn (array &$plan) => $plan['stages'][3]['name'] = 'X', null],
]);

test('cancel and restore', function () {
    $order = createOrder();
    $this->postJson("/api/orders/{$order->id}/cancel", ['version' => 1])->assertJsonValidationErrors('reason');

    $cancelled = $this->postJson("/api/orders/{$order->id}/cancel", ['version' => 1, 'reason' => 'No budget'])->assertOk()->json('data');
    expect($cancelled)->toMatchArray(['state' => 'cancelled', 'cancelReason' => 'No budget', 'forecast' => null]);

    act($order, 'Drawing', 'start')->assertJsonValidationErrors('stage');
    $this->putJson("/api/orders/{$order->id}", planOf($order))->assertJsonValidationErrors('order');
    expect($this->getJson('/api/orders')->json('data'))->toBe([])
        ->and($this->getJson('/api/orders?state=cancelled')->json('data'))->toHaveCount(1);

    $this->travelTo('2026-03-09 10:00:00');
    $this->postJson("/api/orders/{$order->id}/restore", ['version' => 2])->assertOk()
        ->assertJsonPath('data.state', 'active')
        ->assertJsonPath('data.stages.0.start', '2026-03-09');
});

test('an order completes with its last stage and opens again with a new one', function () {
    $order = createOrder(['stages' => [['key' => 'a', 'name' => 'Only', 'team' => 'shop', 'durationDays' => 1, 'dependsOn' => []]]]);
    act($order, 'Only', 'start')->assertOk();
    act($order, 'Only', 'finish')->assertOk()->assertJsonPath('data.state', 'completed');
    expect($this->getJson('/api/orders?state=completed')->json('data'))->toHaveCount(1);

    $plan = planOf($order);
    $plan['stages'][] = ['key' => 'new-1', 'name' => 'Repaint', 'team' => 'shop', 'durationDays' => 1, 'dependsOn' => []];
    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk()->assertJsonPath('data.state', 'active');
});

test('a change between stages with the same name is not lost', function () {
    $panel = fn (string $key, int $days) => ['key' => $key, 'name' => 'Panel', 'team' => 'shop', 'durationDays' => $days, 'notBefore' => null, 'dependsOn' => []];
    $order = createOrder(['stages' => [$panel('a', 1), $panel('b', 10), ['name' => 'Paint', 'dependsOn' => ['a']] + $panel('c', 1)]]);
    $plan = planOf($order);
    $plan['stages'][2]['dependsOn'] = [$plan['stages'][1]['key']];

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk()->assertJsonPath('data.version', 2);
    $this->putJson("/api/orders/{$order->id}", $plan)->assertConflict();

    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes'))->toBe([
        ['field' => 'dependsOn', 'stage' => 'Paint', 'from' => 'Panel (stage 1)', 'to' => 'Panel (stage 2)', 'hidden' => false],
    ]);
});

test('renaming or moving a stage says nothing false about the stages after it', function () {
    $order = createOrder();
    $plan = planOf($order);
    $plan['stages'][3]['name'] = 'Oiling';
    [$plan['stages'][2], $plan['stages'][3]] = [$plan['stages'][3], $plan['stages'][2]];

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk();

    expect(array_column($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes'), 'field'))->toBe(['stageOrder', 'name']);
});

test('an id that does not fit into the database is just not found', function () {
    $this->actingAs(manager())->getJson('/api/orders/99999999999999999999')->assertNotFound();
});

test('stages with the same name keep their labels when they change places', function () {
    $panel = fn (string $key) => ['key' => $key, 'name' => 'Panel', 'team' => 'shop', 'durationDays' => 1, 'notBefore' => null, 'dependsOn' => []];
    $order = createOrder(['stages' => [$panel('a'), $panel('b')]]);
    $plan = planOf($order);
    $plan['stages'] = array_reverse($plan['stages']);

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk();

    expect($this->getJson("/api/orders/{$order->id}/history")->json('data.0.changes.0'))->toMatchArray([
        'field' => 'stageOrder', 'from' => 'Panel (stage 1), Panel (stage 2)', 'to' => 'Panel (stage 2), Panel (stage 1)',
    ]);
});

test('an order that started long ago can still be changed', function () {
    $order = createOrder();
    $order->forceFill(['start_date' => Day::of('2020-01-06')])->save();
    $plan = ['title' => 'New title'] + planOf($order->refresh());

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk()->assertJsonPath('data.title', 'New title');
});

test('strange input is refused and is never an error of the server', function (string $field, mixed $value) {
    $input = planInput();
    data_set($input, $field, $value);

    $this->actingAs(manager())->postJson('/api/orders', $input)->assertUnprocessable();
})->with(['startDate', 'dueDate', 'stages.0.notBefore', 'title', 'customerContact'])->with([[1e30], ["a\0b"], [[['x']]]]);

test('a huge plan is refused before it is checked in detail', function () {
    $stages = array_fill(0, 5000, planInput()['stages'][0]);
    $this->actingAs(manager())->postJson('/api/orders', planInput(['stages' => $stages]))->assertJsonValidationErrors('stages');

    $input = planInput();
    $input['stages'][0]['dependsOn'] = array_fill(0, 100_000, 'x');
    $this->postJson('/api/orders', $input)->assertJsonValidationErrors('stages');
});

test('a version that does not fit into the database is refused', function () {
    $order = createOrder();

    $this->putJson("/api/orders/{$order->id}", ['version' => 99999999999] + planOf($order))->assertJsonValidationErrors('version');
});
