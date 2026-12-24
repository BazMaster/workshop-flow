<?php

declare(strict_types=1);

use App\Access\Person;
use App\Access\Role;
use App\Orders\Order;
use App\Workshop\DemoPeople;
use Illuminate\Support\Facades\DB;

test('the demo shows the main situations', function (string $day) {
    config(['workshop.demo' => true]);
    $this->travelTo("{$day} 12:00:00");
    $this->artisan('demo:fill')->assertSuccessful();
    $this->travelTo("{$day} 12:00:00");
    $manager = Person::query()->where('email', 'manager@demo.test')->firstOrFail();
    $orders = collect($this->actingAs($manager)->getJson('/api/orders')->assertOk()->json('data'))->keyBy('title');

    expect($orders)->toHaveCount(6)
        ->and($orders['Oak shop counter']['forecast']['lateDays'])->toBe(0)
        ->and($orders['Oak shop counter']['files'][0]['versions'])->toHaveCount(2)
        ->and($orders['Facade sign with lights']['forecast']['lateDays'])->toBeGreaterThan(0)
        ->and(Order::query()->whereNotNull('completed_at')->count())->toBe(1)
        ->and(Order::query()->whereNotNull('cancelled_at')->count())->toBe(1);

    // The README scenario: a delay of one stage makes this order late.
    $counter = $orders['Oak shop counter'];
    $cutting = collect($counter['stages'])->firstWhere('name', 'Cutting');
    expect($this->putJson("/api/stages/{$cutting['id']}/delay", ['version' => $counter['version'], 'days' => 2, 'reason' => 'x'])->json('data.forecast.lateDays'))
        ->toBeGreaterThan(0);
})->with(['a Wednesday' => '2026-03-04', 'a Saturday' => '2026-03-07', 'a Monday' => '2026-03-09']);

test('filling twice changes nothing, "fresh" starts again', function () {
    config(['workshop.demo' => true]);
    $this->artisan('demo:fill')->assertSuccessful();
    Order::query()->firstOrFail()->update(['title' => 'Changed']);

    $this->artisan('demo:fill')->assertSuccessful();
    expect(Order::query()->where('title', 'Changed')->exists())->toBeTrue();

    $this->artisan('demo:fill --fresh')->assertSuccessful();
    expect(Order::query()->where('title', 'Changed')->exists())->toBeFalse()->and(Order::query()->count())->toBe(8)
        ->and(DB::table('closed_days')->count())->toBe(1);
});

test('demo data never goes to a real database', function (bool $demoMode, bool $realPerson) {
    config(['workshop.demo' => $demoMode]);
    $realPerson && manager();

    $this->artisan('demo:fill --fresh')->assertFailed();
    expect(Order::query()->count())->toBe(0)->and(Person::query()->count())->toBe((int) $realPerson);
})->with(['demo mode is off' => [false, false], 'a real person exists' => [true, true]]);

test('turning the demo off signs demo people out, and only them', function () {
    $demo = DemoPeople::create(Role::Manager);
    DB::table('sessions')->insert(array_map(fn (Person $person) => [
        'id' => "session-{$person->id}", 'user_id' => $person->id, 'payload' => '', 'last_activity' => 0,
    ], [$demo, manager()]));

    $this->artisan('demo:end')->assertSuccessful();

    expect(DB::table('sessions')->pluck('user_id')->all())->toBe([manager()->id]);
});

test('a real person cannot be added while the demo is open', function () {
    config(['workshop.demo' => true]);

    $this->artisan('person:add', ['name' => 'Ana', 'email' => 'ana@example.test', 'role' => 'manager'])->assertFailed();
    expect(Person::query()->count())->toBe(0);
});
