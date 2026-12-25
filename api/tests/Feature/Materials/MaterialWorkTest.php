<?php

declare(strict_types=1);

use App\Orders\Order;
use App\Orders\OrderChanged;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;

beforeEach(fn () => needsMaterials());

/** The newest line of the history. */
function lastEntry(Order $order): array
{
    return test()->getJson("/api/orders/{$order->id}/history")->assertOk()->json('data.0');
}

test('a pasted list is saved in one change', function () {
    $order = createOrder();
    $url = '/api/stages/'.stage($order, 'Cutting')->id.'/materials';

    $data = $this->postJson($url, ['version' => 1, 'items' => [
        ['name' => ' Hinges ', 'quantity' => '24', 'unit' => 'pcs'],
        ['name' => 'Oak oil', 'quantity' => '2.500', 'unit' => 'l'],
        ['name' => 'Drawing pins'],
    ]])->assertCreated()->json('data');

    expect($data['version'])->toBe(2)
        ->and($data['stages'][1]['materials']['items'])->toHaveCount(3)
        ->and($data['stages'][1]['materials']['items'][1])->toMatchArray([
            'name' => 'Oak oil', 'quantity' => '2.5', 'unit' => 'l', 'expectedOn' => null, 'arrivedOn' => null, 'arrivedBy' => null, 'state' => 'no_date',
        ])
        ->and(lastEntry($order))->toMatchArray([
            'action' => 'materials.added', 'stage' => 'Cutting', 'orderVersion' => 2,
        ])
        ->and(array_column(lastEntry($order)['changes'], 'to'))->toBe(['Hinges, 24 pcs', 'Oak oil, 2.5 l', 'Drawing pins']);
    Event::assertDispatched(OrderChanged::class, fn (OrderChanged $event) => $event->version === 2);

    expect($this->getJson('/api/material-names')->json('data'))->toBe(['Drawing pins', 'Oak oil', 'Hinges']);
});

test('wrong input is refused and nothing is saved', function (array $items, string $field) {
    $order = createOrder();

    $this->postJson('/api/stages/'.stage($order, 'Cutting')->id.'/materials', ['version' => 1, 'items' => $items])
        ->assertJsonValidationErrors($field);
    expect(DB::table('stage_materials')->count())->toBe(0)->and($order->fresh()->version)->toBe(1);
})->with([
    'nothing' => [[], 'items'],
    'no name' => [[['name' => 'Hinges'], ['name' => ' ']], 'items.1.name'],
    'a long name' => [[['name' => str_repeat('a', 121)]], 'items.0.name'],
    'a long unit' => [[['name' => 'a', 'unit' => str_repeat('a', 21)]], 'items.0.unit'],
    'zero' => [[['name' => 'a', 'quantity' => '0.0']], 'items.0.quantity'],
    'a negative number' => [[['name' => 'a', 'quantity' => '-1']], 'items.0.quantity'],
    'a comma' => [[['name' => 'a', 'quantity' => '2,5']], 'items.0.quantity'],
    'too many digits' => [[['name' => 'a', 'quantity' => '12345678']], 'items.0.quantity'],
    'a line break after the number' => [[['name' => 'a', 'quantity' => "5\n5"]], 'items.0.quantity'],
    'a huge list' => [array_fill(0, 51, ['name' => 'a']), 'items'],
    'not a list' => [['x' => ['name' => 'a']], 'items'],
]);

test('a stage has a limit of materials', function () {
    $order = createOrder();
    $url = '/api/stages/'.stage($order, 'Cutting')->id.'/materials';
    $fifty = array_fill(0, 50, ['name' => 'a']);
    $this->postJson($url, ['version' => 1, 'items' => $fifty])->assertCreated();
    $this->postJson($url, ['version' => 2, 'items' => $fifty])->assertCreated();

    $this->postJson($url, ['version' => 3, 'items' => [['name' => 'a']]])->assertJsonValidationErrors(['items' => 'at most 100']);
});

test('a material is changed and removed, and the history keeps the old text', function () {
    $order = createOrder();
    $id = material($order, 'Cutting');

    $this->putJson("/api/materials/{$id}", ['version' => 2, 'name' => 'Hinges', 'quantity' => '30', 'unit' => 'pcs'])->assertOk()
        ->assertJsonPath('data.stages.1.materials.items.0.quantity', '30');
    expect(lastEntry($order))->toMatchArray(['action' => 'materials.changed', 'changes' => [
        ['field' => 'material', 'stage' => 'Cutting', 'from' => 'Hinges', 'to' => 'Hinges, 30 pcs', 'hidden' => false],
    ]]);

    // The same values are not a change, however the number is written.
    $this->putJson("/api/materials/{$id}", ['version' => 3, 'name' => 'Hinges', 'quantity' => '30.0', 'unit' => 'pcs'])->assertOk()
        ->assertJsonPath('data.version', 3);

    $this->deleteJson("/api/materials/{$id}?version=3")->assertOk()->assertJsonPath('data.stages.1.materials.items', []);
    expect(lastEntry($order))->toMatchArray(['action' => 'materials.removed'])
        ->and(lastEntry($order)['changes'][0])->toMatchArray(['from' => 'Hinges, 30 pcs', 'to' => null]);
    $this->deleteJson("/api/materials/{$id}?version=4")->assertNotFound();
});

test('a date, an arrival and its undo are in the history with the name of the material', function () {
    $order = createOrder();
    $id = material($order, 'Cutting', expectedOn: '2026-03-06');
    expect(lastEntry($order))->toMatchArray([
        'action' => 'materials.expected', 'stage' => 'Cutting', 'forecastBefore' => '2026-03-10', 'forecastAfter' => '2026-03-12',
        'changes' => [['field' => 'expectedOn', 'stage' => 'Cutting', 'item' => 'Hinges', 'from' => null, 'to' => '2026-03-06', 'hidden' => false]],
    ]);

    $this->actingAs(worker());
    arrived(true, [$order, $id])->assertOk()->assertJsonPath('data.0.stages.1.materials.items.0', [
        'id' => $id, 'name' => 'Hinges', 'quantity' => null, 'unit' => null,
        'expectedOn' => '2026-03-06', 'arrivedOn' => '2026-03-02', 'arrivedBy' => 'Worker', 'state' => 'arrived',
    ]);
    expect(lastEntry($order))->toMatchArray(['action' => 'materials.arrived', 'actor' => ['name' => 'Worker', 'role' => 'worker']]);

    arrived(false, [$order, $id])->assertOk();
    expect(lastEntry($order)['action'])->toBe('materials.arrival_undone')
        ->and(lastEntry($order)['changes'][0])->toMatchArray(['from' => '2026-03-02', 'to' => null]);
});

test('a date is refused in the past, for a wrong year and for what is already here', function () {
    $order = createOrder();
    $id = material($order, 'Cutting', expectedOn: '2026-03-03');

    expectOn('2026-03-01', [$order, $id])->assertJsonValidationErrors(['expectedOn' => 'The date is in the past.']);
    expectOn('2062-03-06', [$order, $id])->assertJsonValidationErrors('expectedOn');
    expectOn('2026-02-31', [$order, $id])->assertJsonValidationErrors('expectedOn');

    // Null means "nobody knows".
    expectOn(null, [$order, $id])->assertOk()->assertJsonPath('data.0.forecastConfirmed', false);
    arrived(true, [$order, $id])->assertOk();
    expectOn('2026-03-06', [$order, $id])->assertJsonValidationErrors(['material' => 'Hinges is already here.']);
});

test('a second tap changes nothing', function () {
    $order = createOrder();
    $id = material($order, 'Cutting');
    $body = ['orders' => selection([$order, $id]), 'arrived' => true];
    $this->putJson('/api/materials/arrived', $body)->assertOk()->assertJsonPath('data.0.version', 3);

    // The same request again, for example from a slow phone: the version is old.
    $this->putJson('/api/materials/arrived', $body)->assertConflict();
    // From a page that already shows the newest order. The day of the first tap stays.
    $this->travelTo('2026-03-04 08:00:00');
    arrived(true, [$order, $id])->assertOk()->assertJsonPath('data.0.version', 3)
        ->assertJsonPath('data.0.stages.1.materials.items.0.arrivedOn', '2026-03-02');
    arrived(false, [$order, $id])->assertOk()->assertJsonPath('data.0.version', 4);
    arrived(false, [$order, $id])->assertOk()->assertJsonPath('data.0.version', 4);
});

test('every change checks the version', function (string $method, string $url, array $body) {
    $order = createOrder();
    $id = material($order, 'Cutting');
    $url = strtr($url, ['{material}' => $id, '{stage}' => stage($order, 'Cutting')->id]);
    $body = isset($body['orders']) ? ['orders' => [['id' => $order->id, 'version' => 1, 'materials' => [$id]]]] + $body : ['version' => 1] + $body;

    $this->json($method, $url, $body)->assertConflict()->assertJson([
        'code' => 'order_changed', 'order' => ['id' => $order->id, 'version' => 2], 'changes' => [['action' => 'materials.added']],
    ]);
    unset($body['version'], $body['orders'][0]['version']);
    $this->json($method, $url, $body)->assertUnprocessable();
    expect($order->fresh()->version)->toBe(2);
})->with([
    'add' => ['POST', '/api/stages/{stage}/materials', ['items' => [['name' => 'x']]]],
    'change' => ['PUT', '/api/materials/{material}', ['name' => 'x']],
    'remove' => ['DELETE', '/api/materials/{material}', []],
    'expected' => ['PUT', '/api/materials/expected', ['orders' => [], 'expectedOn' => '2026-03-06']],
    'arrived' => ['PUT', '/api/materials/arrived', ['orders' => [], 'arrived' => true]],
]);

test('one delivery for several orders is marked in all of them, from the lowest number', function () {
    $orders = [createOrder(), createOrder(), createOrder()];
    $selected = array_map(fn (Order $order) => [$order, material($order, 'Cutting')], $orders);
    material($orders[0], 'Painting', 'Stays');
    DB::enableQueryLog();

    $data = arrived(true, $selected[2], $selected[0], $selected[1])->assertOk()->json('data');

    $locked = array_filter(DB::getQueryLog(), fn (array $query) => str_contains($query['query'], '"orders"') && str_contains($query['query'], 'for update'));
    expect(array_map(fn (array $query) => $query['bindings'][0], array_values($locked)))->toBe(array_column($orders, 'id'))
        ->and(array_column($data, 'id'))->toBe(array_column($orders, 'id'))
        ->and(DB::table('stage_materials')->whereNull('arrived_on')->pluck('name')->all())->toBe(['Stays']);
});

test('if one of the orders has changed, none is marked and the answer names it', function () {
    [$first, $second] = [createOrder(), createOrder()];
    $selected = selection([$first, material($first, 'Cutting')], [$second, material($second, 'Cutting')]);
    act($second, 'Drawing', 'start')->assertOk();

    $this->putJson('/api/materials/arrived', ['orders' => $selected, 'arrived' => true])->assertConflict()
        ->assertJsonPath('order.number', $second->number())
        ->assertJsonPath('changes.0.action', 'stage.started');

    expect(DB::table('stage_materials')->whereNotNull('arrived_on')->count())->toBe(0)
        ->and($first->fresh()->version)->toBe(2)
        ->and(DB::table('history')->where('order_id', $first->id)->count())->toBe(2);
});

test('several stages of one order are one line in the history', function () {
    $order = createOrder();
    $ids = [material($order, 'Cutting'), material($order, 'Painting', 'Oil')];

    arrived(true, [$order, ...$ids])->assertOk()->assertJsonPath('data.0.version', 4);

    expect(lastEntry($order)['stage'])->toBeNull()
        ->and(array_column(lastEntry($order)['changes'], 'stage', 'item'))->toBe(['Hinges' => 'Cutting', 'Oil' => 'Painting']);
});

test('a strange selection is refused', function (Closure $orders) {
    [$first, $second] = [createOrder(), createOrder()];
    $orders = $orders($first, $second, material($first, 'Cutting'), material($second, 'Cutting'));

    $this->putJson('/api/materials/arrived', ['orders' => $orders, 'arrived' => true])->assertUnprocessable();
    expect(DB::table('stage_materials')->whereNotNull('arrived_on')->count())->toBe(0);
})->with([
    'nothing' => [fn () => []],
    'no materials' => [fn ($first) => [['id' => $first->id, 'version' => 2, 'materials' => []]]],
    'a material of another order' => [fn ($first, $second, $one, $two) => [['id' => $first->id, 'version' => 2, 'materials' => [$one, $two]]]],
    'the same order twice' => [fn ($first, $second, $one) => array_fill(0, 2, ['id' => $first->id, 'version' => 2, 'materials' => [$one]])],
    'too many' => [fn ($first) => [['id' => $first->id, 'version' => 2, 'materials' => range(1, 201)]]],
    'text' => [fn () => 'all'],
    'text inside' => [fn () => ['all', ['materials' => 'all']]],
]);

test('a cancelled order and a done stage are locked', function () {
    $order = createOrder();
    $id = material($order, 'Drawing');
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk()->assertJsonPath('data.stages.0.materials.can', ['change' => false, 'setDate' => false, 'arrive' => true]);
    $version = $order->fresh()->version;

    $this->putJson("/api/materials/{$id}", ['version' => $version, 'name' => 'x'])->assertJsonValidationErrors(['material' => 'Drawing is done']);
    expectOn('2026-03-06', [$order, $id])->assertJsonValidationErrors(['material' => 'Drawing is done']);
    // Somebody may still find out that it is here.
    arrived(true, [$order, $id])->assertOk();

    $this->postJson("/api/orders/{$order->id}/cancel", ['version' => $order->fresh()->version, 'reason' => 'x'])->assertOk()
        ->assertJsonPath('data.stages.1.materials.can', ['change' => false, 'setDate' => false, 'arrive' => false]);
    arrived(false, [$order, $id])->assertJsonValidationErrors(['material' => 'is cancelled']);
    $this->postJson('/api/stages/'.stage($order, 'Cutting')->id.'/materials', ['version' => $order->fresh()->version, 'items' => [['name' => 'x']]])
        ->assertJsonValidationErrors(['material' => 'is cancelled']);
});

test('a stage may start without its materials, and the history says what was missing', function () {
    $order = createOrder();
    material($order, 'Drawing', 'Laser meter');
    $paper = material($order, 'Drawing', 'Paper');
    material($order, 'Drawing', 'Pencils', '2026-03-06');
    arrived(true, [$order, $paper])->assertOk();

    act($order, 'Drawing', 'start')->assertOk();

    expect(lastEntry($order)['action'])->toBe('stage.started')
        ->and(lastEntry($order)['changes'])->toBe([
            ['field' => 'startedWithout', 'stage' => 'Drawing', 'from' => null, 'to' => 'Laser meter, Pencils', 'hidden' => false],
        ]);

    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();
    expect(lastEntry($order)['changes'])->toBe([]);
});

test('a stage that is removed from the plan takes its materials with it', function () {
    $order = createOrder();
    material($order, 'Assembly');
    $kept = material($order, 'Cutting');
    $plan = planOf($order);
    array_pop($plan['stages']);

    $this->putJson("/api/orders/{$order->id}", $plan)->assertOk();

    expect(DB::table('stage_materials')->pluck('id')->all())->toBe([$kept]);
});

test('the migration goes back and forward on a database with data', function () {
    $order = createOrder();
    material($order, 'Cutting', expectedOn: '2026-03-06');
    $migration = require app_path('Materials/migrations/2026_12_25_000001_create_stage_materials.php');

    $migration->down();
    expect(Schema::hasTable('stage_materials'))->toBeFalse()
        ->and(DB::table('stages')->count())->toBe(5)
        ->and(DB::table('history')->count())->toBe(3);

    $migration->up();
    $this->getJson("/api/orders/{$order->id}")->assertOk()
        ->assertJsonPath('data.forecast.finish', '2026-03-10')
        ->assertJsonPath('data.stages.1.materials.items', []);
});
