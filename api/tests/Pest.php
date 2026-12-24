<?php

declare(strict_types=1);

use App\Access\Person;
use App\Access\Role;
use App\Orders\Order;
use App\Orders\Stage;
use Illuminate\Http\UploadedFile;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature');

function person(Role $role): Person
{
    return Person::query()->firstOrCreate(
        ['email' => "{$role->value}@example.test"],
        ['name' => ucfirst($role->value), 'role' => $role, 'password' => 'correct horse battery'],
    );
}

function manager(): Person
{
    return person(Role::Manager);
}

function designer(): Person
{
    return person(Role::Designer);
}

function worker(): Person
{
    return person(Role::Worker);
}

/**
 * The order form for the example in docs/domain.md.
 *
 * @param  array<string, mixed>  $changes
 * @return array<string, mixed>
 */
function planInput(array $changes = []): array
{
    $stage = fn (string $key, string $name, string $team, int $days, array $dependsOn = []) => [
        'key' => $key, 'name' => $name, 'team' => $team, 'durationDays' => $days, 'notBefore' => null, 'dependsOn' => $dependsOn,
    ];

    return [
        'title' => 'Shop counter',
        'customer' => 'Juniper Books',
        'customerContact' => 'Ada Quill',
        'internalNote' => 'Discount agreed',
        'startDate' => '2026-03-02',
        'dueDate' => '2026-03-11',
        'stages' => [
            $stage('drawing', 'Drawing', 'design', 2),
            $stage('cutting', 'Cutting', 'shop', 2, ['drawing']),
            $stage('lettering', 'Sign lettering', 'shop', 3, ['drawing']),
            $stage('painting', 'Painting', 'shop', 2, ['cutting']),
            $stage('assembly', 'Assembly', 'shop', 1, ['painting', 'lettering']),
        ],
        ...$changes,
    ];
}

/** Creates the example order through the API and returns it. */
function createOrder(array $changes = []): Order
{
    $id = test()->actingAs(manager())->postJson('/api/orders', planInput($changes))->assertCreated()->json('data.id');

    return Order::query()->findOrFail($id);
}

function stage(Order $order, string $name): Stage
{
    return $order->stages()->where('name', $name)->firstOrFail();
}

/** Does something with a stage as the manager, with the current version of the order. */
function act(Order $order, string $stage, string $action, array $body = []): TestResponse
{
    $method = in_array($action, ['delay', 'hold', 'dates'], true) ? 'putJson' : 'postJson';

    return test()->actingAs(manager())->{$method}(
        '/api/stages/'.stage($order, $stage)->id.'/'.$action,
        ['version' => $order->fresh()->version, ...$body],
    );
}

/** The saved plan as the order form would send it back. */
function planOf(Order $order): array
{
    $data = test()->actingAs(manager())->getJson("/api/orders/{$order->id}")->json('data');

    return [
        ...array_intersect_key($data, array_flip(['version', 'title', 'customer', 'customerContact', 'internalNote', 'startDate', 'dueDate'])),
        'stages' => array_map(fn (array $stage) => [
            'key' => (string) $stage['id'],
            'dependsOn' => array_map(strval(...), $stage['dependsOn']),
            ...array_intersect_key($stage, array_flip(['name', 'team', 'durationDays', 'notBefore'])),
        ], $data['stages']),
    ];
}

/**
 * A real file on the disk. Laravel's fake files guess the type from the name, so they cannot test content checks.
 */
function upload(string $name, string $content): UploadedFile
{
    $path = (string) tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $content);

    return new UploadedFile($path, $name, test: true);
}

function picture(string $name = 'photo.png'): UploadedFile
{
    return upload($name, (string) base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true));
}
