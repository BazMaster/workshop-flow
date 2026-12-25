<?php

declare(strict_types=1);

use App\Access\Role;
use App\Orders\Order;
use Illuminate\Support\Facades\DB;

/*
 * Every cell of the materials table in docs/permissions.md. All requests are correct, so an allowed one must succeed.
 */

beforeEach(fn () => needsMaterials());

dataset('stages and actions', function () {
    $all = [Role::Manager, Role::Designer, Role::Worker];
    $change = [Role::Manager, Role::Designer];

    foreach (['office' => $change, 'design' => $change, 'shop' => $all] as $team => $arrive) {
        foreach (['add' => $change, 'change' => $change, 'remove' => $change, 'expected' => [Role::Manager], 'preview' => [Role::Manager],
            'arrived' => $arrive, 'undo' => $arrive, 'names' => $change, 'see' => $all] as $action => $allowed) {
            yield "{$action}, {$team} stage" => [$action, $team, $allowed];
        }
    }
});

/** An order with one stage and one material. @return array{Order, int} */
function orderFor(string $team): array
{
    $order = createOrder(['stages' => [['key' => 'a', 'name' => 'Work', 'team' => $team, 'durationDays' => 1, 'dependsOn' => []]]]);

    return [$order, material($order, 'Work')];
}

function materialRequest(string $action, Order $order, int $id): array
{
    $version = $order->fresh()->version;
    $orders = selection([$order, $id]);

    return match ($action) {
        'add' => ['POST', '/api/stages/'.stage($order, 'Work')->id.'/materials', ['version' => $version, 'items' => [['name' => 'x']]]],
        'change' => ['PUT', "/api/materials/{$id}", ['version' => $version, 'name' => 'x']],
        'remove' => ['DELETE', "/api/materials/{$id}", ['version' => $version]],
        'expected' => ['PUT', '/api/materials/expected', ['orders' => $orders, 'expectedOn' => '2026-03-06']],
        'preview' => ['POST', '/api/materials/expected/preview', ['materials' => [$id], 'expectedOn' => '2026-03-06']],
        'arrived' => ['PUT', '/api/materials/arrived', ['orders' => $orders, 'arrived' => true]],
        'undo' => ['PUT', '/api/materials/arrived', ['orders' => $orders, 'arrived' => false]],
        'names' => ['GET', '/api/material-names', []],
        'see' => ['GET', "/api/orders/{$order->id}", []],
    };
}

test('roles', function (string $action, string $team, array $allowed) {
    foreach (Role::cases() as $role) {
        [$order, $id] = orderFor($team);

        if ($action === 'undo') {
            arrived(true, [$order, $id])->assertOk();
        }

        $before = [$order->fresh()->version, DB::table('stage_materials')->orderBy('id')->get()->all()];
        $status = $this->actingAs(person($role))->json(...materialRequest($action, $order, $id))->getStatusCode();

        if (in_array($role, $allowed, true)) {
            expect($status)->toBeIn([200, 201]);
        } else {
            expect($status)->toBe(403, "{$role->value} must not be able to do this: {$action}, {$team}")
                ->and([$order->fresh()->version, DB::table('stage_materials')->orderBy('id')->get()->all()])->toEqual($before);
        }
    }
})->with('stages and actions');

test('guests get nothing', function (string $action) {
    [$order, $id] = orderFor('shop');
    $request = materialRequest($action, $order, $id);
    auth()->forgetGuards();

    $this->json(...$request)->assertUnauthorized();
})->with(['add', 'change', 'remove', 'expected', 'preview', 'arrived', 'names']);

test('a worker cannot hide a material of another team among the own ones', function () {
    [$shop, $own] = orderFor('shop');
    [$design, $foreign] = orderFor('design');
    $this->actingAs(worker());

    arrived(true, [$shop, $own], [$design, $foreign])->assertForbidden();
    // Under the number of the own order.
    arrived(true, [$shop, $own, $foreign])->assertForbidden();

    expect(DB::table('stage_materials')->whereNotNull('arrived_on')->count())->toBe(0);
});

test('a designer changes the list only until the stage starts, a manager also later', function (string $action) {
    [$order, $id] = orderFor('design');
    act($order, 'Work', 'start')->assertOk();

    $this->actingAs(designer())->json(...materialRequest($action, $order, $id))
        ->assertJsonValidationErrors(['material' => 'Work has already started. Only a manager can change its materials now.']);
    $this->actingAs(manager())->json(...materialRequest($action, $order, $id))->assertSuccessful();
})->with(['add', 'change', 'remove']);

test('"can" tells the browser the truth', function () {
    [$order] = orderFor('office');
    $can = fn () => array_keys(array_filter($this->getJson("/api/orders/{$order->id}")->json('data.stages.0.materials.can')));

    expect($this->actingAs(manager()) ? $can() : [])->toBe(['change', 'setDate', 'arrive'])
        ->and($this->actingAs(designer()) ? $can() : [])->toBe(['change', 'arrive'])
        ->and($this->actingAs(worker()) ? $can() : [])->toBe([]);

    act($order, 'Work', 'start')->assertOk();
    expect($this->actingAs(designer()) ? $can() : [])->toBe(['arrive'])
        ->and($this->actingAs(manager()) ? $can() : [])->toBe(['change', 'setDate', 'arrive']);
});
