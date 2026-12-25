<?php

declare(strict_types=1);

use App\Access\Person;
use App\Orders\Forecast;
use App\Orders\NoStageNeeds;
use App\Orders\Order;
use App\Orders\StageNeeds;
use App\Workshop\Workshop;
use Illuminate\Support\Facades\DB;

beforeEach(fn () => needsMaterials());

/** @return array<string, string> "start..finish" by stage */
function spans(Order $order): array
{
    $stages = test()->getJson("/api/orders/{$order->id}")->assertOk()->json('data.stages');

    return array_map(fn (array $stage) => "{$stage['start']}..{$stage['finish']}", array_column($stages, null, 'name'));
}

test('the documented example: hinges that come on Friday move the stage, the next ones and the finish', function () {
    $order = createOrder();
    $id = material($order, 'Cutting');

    $data = expectOn('2026-03-06', [$order, $id])->assertOk()->json('data.0');

    expect($data['forecast'])->toBe(['finish' => '2026-03-12', 'lateDays' => 1])
        ->and($data['forecastConfirmed'])->toBeTrue()
        ->and(spans($order))->toBe([
            'Drawing' => '2026-03-02..2026-03-03',
            'Cutting' => '2026-03-06..2026-03-09',
            'Sign lettering' => '2026-03-04..2026-03-06',
            'Painting' => '2026-03-10..2026-03-11',
            'Assembly' => '2026-03-12..2026-03-12',
        ])
        // The day is a fact about the material. The plan of the stage stays as the manager wrote it.
        ->and($data['stages'][1]['notBefore'])->toBeNull()
        ->and($data['stages'][1]['holdUntil'])->toBeNull()
        ->and($data['stages'][1]['baselineStart'])->toBe('2026-03-04');
});

test('a stage starts on the first working day on which everything is there', function (array $days, string $start) {
    $this->actingAs(manager())->postJson('/api/closed-days', ['from' => '2026-03-09', 'to' => '2026-03-09'])->assertCreated();
    $order = createOrder();

    foreach ($days as $index => $day) {
        material($order, 'Cutting', "Material {$index}", $day);
    }

    expect(spans($order)['Cutting'])->toStartWith($start.'..');
})->with([
    'the day itself' => [['2026-03-05'], '2026-03-05'],
    'before the stage is ready anyway' => [['2026-03-03'], '2026-03-04'],
    'the latest of several' => [['2026-03-05', '2026-03-06', '2026-03-04'], '2026-03-06'],
    'Saturday, and Monday is closed' => [['2026-03-07'], '2026-03-10'],
    'a closed day' => [['2026-03-09'], '2026-03-10'],
]);

test('the later of the plan, the hold and the material wins', function () {
    $order = createOrder();
    material($order, 'Cutting', expectedOn: '2026-03-10');
    act($order, 'Cutting', 'hold', ['until' => '2026-03-06', 'reason' => 'x'])->assertOk();
    expect(spans($order)['Cutting'])->toStartWith('2026-03-10');

    act($order, 'Cutting', 'hold', ['until' => '2026-03-12', 'reason' => 'x'])->assertOk();
    expect(spans($order)['Cutting'])->toStartWith('2026-03-12');

    $this->putJson("/api/orders/{$order->id}", array_replace_recursive(planOf($order), ['stages' => [1 => ['notBefore' => '2026-03-13']]]))->assertOk();
    expect(spans($order)['Cutting'])->toStartWith('2026-03-13');
});

test('a material without a date moves nothing, but the forecast is not confirmed', function () {
    $order = createOrder();
    $before = spans($order);
    $hinges = material($order, 'Assembly');
    $glue = material($order, 'Assembly', 'Glue', '2026-03-12');

    $data = $this->getJson("/api/orders/{$order->id}")->json('data');
    expect($data['forecastConfirmed'])->toBeFalse()
        ->and($data['stages'][4]['materials']['items'][0])->toMatchArray(['state' => 'no_date', 'expectedOn' => null])
        // The dates that are known still count.
        ->and($data['forecast']['finish'])->toBe('2026-03-12')
        ->and($this->getJson('/api/orders')->json('data.0.forecastConfirmed'))->toBeFalse();

    arrived(true, [$order, $glue])->assertOk()->assertJsonPath('data.0.forecastConfirmed', false);
    expect(spans($order))->toBe($before);
    arrived(true, [$order, $hinges])->assertOk()->assertJsonPath('data.0.forecastConfirmed', true);
});

test('a late material moves the stage with today until somebody marks it', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    $id = material($order, 'Cutting', expectedOn: '2026-03-05');
    $state = fn () => $this->getJson("/api/orders/{$order->id}")->json('data.stages.1.materials.items.0.state');

    // On the day itself it is not late yet.
    $this->travelTo('2026-03-05 10:00:00');
    expect($state())->toBe('expected')->and(spans($order)['Cutting'])->toStartWith('2026-03-05');

    $this->travelTo('2026-03-06 10:00:00');
    expect($state())->toBe('late')->and(spans($order)['Cutting'])->toStartWith('2026-03-06');

    // Sunday: the next working day.
    $this->travelTo('2026-03-08 10:00:00');
    expect(spans($order)['Cutting'])->toStartWith('2026-03-09');

    $this->travelTo('2026-03-10 10:00:00');
    expect(spans($order)['Cutting'])->toStartWith('2026-03-10');
    arrived(true, [$order, $id])->assertOk()->assertJsonPath('data.0.stages.1.materials.items.0.state', 'arrived');
});

test('materials do not move work that has started', function () {
    $order = createOrder();
    $hinges = material($order, 'Drawing');
    act($order, 'Drawing', 'start')->assertOk()->assertJsonPath('data.forecastConfirmed', true);
    $before = spans($order);

    expectOn('2026-03-20', [$order, $hinges])->assertOk();
    expect(spans($order))->toBe($before);

    // After a wrong tap is undone, the stage waits again.
    act($order, 'Drawing', 'step-back', ['reason' => 'x'])->assertOk();
    expect(spans($order)['Drawing'])->toStartWith('2026-03-20');
});

test('taking back "arrived" brings the old date back', function () {
    $order = createOrder();
    $id = material($order, 'Cutting', expectedOn: '2026-03-10');
    $waiting = spans($order);

    arrived(true, [$order, $id])->assertOk();
    expect(spans($order)['Cutting'])->toStartWith('2026-03-04');

    arrived(false, [$order, $id])->assertOk()->assertJsonPath('data.0.stages.1.materials.items.0.arrivedBy', null);
    expect(spans($order))->toBe($waiting);
});

test('orders without materials have the same dates with the module and without it', function () {
    config(['workshop.demo' => true]);
    $this->travelTo('2026-03-04 12:00:00');
    $this->artisan('demo:fill')->assertSuccessful();
    $this->travelTo('2026-03-04 12:00:00');
    DB::table('stage_materials')->delete();

    $dates = function (StageNeeds $needs): array {
        $forecast = new Forecast(app(Workshop::class), $needs);

        return Order::query()->with(Order::DETAILS)->orderBy('id')->get()
            ->map(fn (Order $order) => json_encode([
                $order->id,
                $forecast->of($order)?->finish->toString(),
                array_map(fn ($stage) => $stage->start->toString().'..'.$stage->finish->toString(), $forecast->of($order)->stages ?? []),
                $forecast->isConfirmed($order),
            ]))->all();
    };

    expect($dates(app(StageNeeds::class)))->toHaveCount(8)->toBe($dates(new NoStageNeeds));
});

test('the consequence of a date is shown before it is saved', function () {
    $first = createOrder();
    $second = createOrder(['dueDate' => '2026-03-20']);
    $ids = [material($first, 'Cutting'), material($second, 'Assembly')];
    $versions = Order::query()->sum('version');

    $this->postJson('/api/materials/expected/preview', ['materials' => $ids, 'expectedOn' => '2026-03-06'])->assertOk()->assertExactJson(['data' => [
        ['orderId' => $first->id, 'number' => $first->number(), 'dueDate' => '2026-03-11', 'finishBefore' => '2026-03-10', 'finishAfter' => '2026-03-12', 'lateDays' => 1, 'confirmed' => true],
        ['orderId' => $second->id, 'number' => $second->number(), 'dueDate' => '2026-03-20', 'finishBefore' => '2026-03-10', 'finishAfter' => '2026-03-10', 'lateDays' => 0, 'confirmed' => true],
    ]]);

    expect(Order::query()->sum('version'))->toBe($versions)
        ->and(DB::table('stage_materials')->whereNotNull('expected_on')->count())->toBe(0);
});

test('a board of many orders does not ask the database more often than a board of one', function (string $state) {
    $count = function () use ($state): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson("/api/orders?state={$state}")->assertOk();
        DB::disableQueryLog();

        return count(DB::getQueryLog());
    };
    $add = function () use ($state): void {
        $order = createOrder();
        $id = material($order, 'Cutting', expectedOn: '2026-03-06');
        material($order, 'Painting', 'Oil');
        arrived(true, [$order, $id])->assertOk();

        if ($state === 'cancelled') {
            $this->postJson("/api/orders/{$order->id}/cancel", ['version' => $order->fresh()->version, 'reason' => 'x'])->assertOk();
        }
    };

    $add();
    $one = $count();
    array_map($add, range(1, 4));

    expect($count())->toBe($one)->and($this->getJson("/api/orders?state={$state}")->json('data'))->toHaveCount(5);
})->with(['active', 'cancelled']);

test('the demo shows every state of a delivery, and a later date makes the counter late', function (string $day) {
    config(['workshop.demo' => true]);
    $this->travelTo("{$day} 12:00:00");
    $this->artisan('demo:fill')->assertSuccessful();
    $this->travelTo("{$day} 12:00:00");
    $this->actingAs(Person::query()->where('email', 'manager@demo.test')->firstOrFail());
    $orders = collect($this->getJson('/api/orders')->json('data'))->keyBy('title');
    $states = $orders->flatMap(fn (array $order) => data_get($order, 'stages.*.materials.items.*.state'))->unique()->sort()->values()->all();

    expect($states)->toBe(['arrived', 'expected', 'late', 'no_date'])
        ->and($orders['Oak shop counter']['forecast']['lateDays'])->toBe(0)
        ->and($orders['Four market stall frames']['forecastConfirmed'])->toBeFalse();

    $counter = $orders['Oak shop counter'];
    $hinges = collect($counter['stages'])->firstWhere('name', 'Assembly')['materials']['items'][0]['id'];
    $this->putJson('/api/materials/expected', [
        'orders' => [['id' => $counter['id'], 'version' => $counter['version'], 'materials' => [$hinges]]],
        'expectedOn' => date('Y-m-d', (int) strtotime("{$day} +14 days")),
    ])->assertOk();
    expect($this->getJson("/api/orders/{$counter['id']}")->json('data.forecast.lateDays'))->toBeGreaterThan(0);
})->with(['a Wednesday' => '2026-03-04', 'a Saturday' => '2026-03-07', 'a Monday' => '2026-03-09']);
