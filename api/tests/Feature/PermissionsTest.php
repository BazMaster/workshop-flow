<?php

declare(strict_types=1);

use App\Access\Role;
use App\Orders\Order;
use App\Orders\Stage;

/*
 * Every cell of the table in docs/permissions.md.
 * "Allowed" means the role check passes: the answer may still be 409 or 422 for other reasons, but never 403.
 */

dataset('actions', [
    'create an order' => ['POST', '/api/orders', [Role::Manager]],
    'change a plan' => ['PUT', '/api/orders/{order}', [Role::Manager]],
    'cancel an order' => ['POST', '/api/orders/{order}/cancel', [Role::Manager]],
    'restore an order' => ['POST', '/api/orders/{order}/restore', [Role::Manager]],
    'start an office stage' => ['POST', '/api/stages/{office}/start', [Role::Manager]],
    'start a design stage' => ['POST', '/api/stages/{design}/start', [Role::Manager, Role::Designer]],
    'start a shop stage' => ['POST', '/api/stages/{shop}/start', [Role::Manager, Role::Worker]],
    'finish an office stage' => ['POST', '/api/stages/{office}/finish', [Role::Manager]],
    'finish a design stage' => ['POST', '/api/stages/{design}/finish', [Role::Manager, Role::Designer]],
    'finish a shop stage' => ['POST', '/api/stages/{shop}/finish', [Role::Manager, Role::Worker]],
    'delay an office stage' => ['PUT', '/api/stages/{office}/delay', [Role::Manager]],
    'delay a design stage' => ['PUT', '/api/stages/{design}/delay', [Role::Manager, Role::Designer]],
    'delay a shop stage' => ['PUT', '/api/stages/{shop}/delay', [Role::Manager, Role::Worker]],
    'hold an office stage' => ['PUT', '/api/stages/{office}/hold', [Role::Manager]],
    'hold a design stage' => ['PUT', '/api/stages/{design}/hold', [Role::Manager, Role::Designer]],
    'hold a shop stage' => ['PUT', '/api/stages/{shop}/hold', [Role::Manager, Role::Worker]],
    'move a stage back' => ['POST', '/api/stages/{shop}/step-back', [Role::Manager]],
    'correct the dates of an office stage' => ['PUT', '/api/stages/{office}/dates', [Role::Manager]],
    'correct the dates of a design stage' => ['PUT', '/api/stages/{design}/dates', [Role::Manager]],
    'correct the dates of a shop stage' => ['PUT', '/api/stages/{shop}/dates', [Role::Manager]],
    'close a day' => ['POST', '/api/closed-days', [Role::Manager]],
    'open a closed day' => ['DELETE', '/api/closed-days/2026-03-06', [Role::Manager]],
    'see the closed days' => ['GET', '/api/closed-days', [Role::Manager, Role::Designer, Role::Worker]],
    'upload a file' => ['POST', '/api/orders/{order}/files', [Role::Manager, Role::Designer]],
    'upload a new version' => ['POST', '/api/files/{file}/versions', [Role::Manager, Role::Designer]],
    'see the board' => ['GET', '/api/orders', [Role::Manager, Role::Designer, Role::Worker]],
    'see an order' => ['GET', '/api/orders/{order}', [Role::Manager, Role::Designer, Role::Worker]],
    'see the history' => ['GET', '/api/orders/{order}/history', [Role::Manager, Role::Designer, Role::Worker]],
    'download a file' => ['GET', '/api/file-versions/{fileVersion}/download', [Role::Manager, Role::Designer, Role::Worker]],
]);

function realUrl(string $url): string
{
    $order = createOrder(['stages' => array_map(fn (string $team) => [
        'key' => $team, 'name' => $team, 'team' => $team, 'durationDays' => 1, 'dependsOn' => [],
    ], ['office', 'design', 'shop'])]);
    test()->post("/api/orders/{$order->id}/files", [
        'version' => 1, 'file' => picture(),
    ])->assertCreated();
    $file = $order->files()->firstOrFail();
    test()->postJson('/api/closed-days', ['from' => '2026-03-06', 'to' => '2026-03-06'])->assertCreated();

    return strtr($url, [
        '{order}' => $order->id,
        '{file}' => $file->id,
        '{fileVersion}' => $file->versions->firstOrFail()->id,
        ...Stage::query()->pluck('id', 'team')->mapWithKeys(fn (int $id, string $team) => ["{{$team}}" => $id])->all(),
    ]);
}

test('roles', function (string $method, string $url, array $allowed) {
    $url = realUrl($url);
    $before = Order::query()->sum('version');

    foreach (Role::cases() as $role) {
        $status = $this->actingAs(person($role))->json($method, $url)->getStatusCode();

        if (in_array($role, $allowed, true)) {
            expect($status)->toBeLessThan(500)->not->toBeIn([401, 403, 404]);
        } else {
            expect($status)->toBe(403, "{$role->value} must not be able to {$method} {$url}")
                ->and(Order::query()->sum('version'))->toBe($before);
        }
    }
})->with('actions');

test('guests get nothing', function (string $method, string $url) {
    $url = realUrl($url);
    auth()->forgetGuards();

    $this->json($method, $url)->assertUnauthorized();
})->with('actions');

test('a worker cannot do a manager action even with a correct request', function () {
    $order = createOrder();
    $plan = planOf($order);

    $this->actingAs(worker());
    $this->putJson("/api/orders/{$order->id}", [...$plan, 'dueDate' => '2026-04-01'])->assertForbidden();
    $this->postJson("/api/orders/{$order->id}/cancel", ['version' => 1, 'reason' => 'x'])->assertForbidden();

    expect($order->fresh()->due_date->toString())->toBe('2026-03-11')
        ->and($order->fresh()->cancelled_at)->toBeNull();
});

test('only managers see the internal note, in the order, the list, the history and a conflict', function () {
    $order = createOrder();
    $this->putJson("/api/orders/{$order->id}", [...planOf($order), 'internalNote' => 'Top secret'])->assertOk();
    $stage = stage($order, 'Drawing')->id;

    $answers = fn () => [
        $this->getJson("/api/orders/{$order->id}")->assertOk()->getContent(),
        $this->getJson('/api/orders')->assertOk()->getContent(),
        $this->getJson("/api/orders/{$order->id}/history")->assertOk()->getContent(),
        $this->postJson("/api/stages/{$stage}/start", ['version' => 1])->getContent(),
    ];

    foreach ($answers() as $answer) {
        expect($answer)->toContain('Top secret');
    }

    foreach ([[designer(), 'Drawing'], [worker(), 'Cutting']] as [$person, $ownStage]) {
        $this->actingAs($person);
        $stage = stage($order, $ownStage)->id;
        $this->postJson("/api/stages/{$stage}/start", ['version' => 1])->assertConflict();

        foreach ($answers() as $answer) {
            expect($answer)->not->toContain('Top secret')->not->toContain('Discount agreed');
        }
    }

    $change = $this->actingAs(worker())->getJson("/api/orders/{$order->id}/history")->json('data.0.changes.0');
    expect($change)->toBe(['field' => 'internalNote', 'stage' => null, 'from' => null, 'to' => null, 'hidden' => true]);
    expect($this->getJson("/api/orders/{$order->id}")->json('data'))->not->toHaveKey('internalNote');
});

test('"can" tells the browser the truth', function () {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    act($order, 'Drawing', 'finish')->assertOk();
    act($order, 'Cutting', 'start')->assertOk();
    $can = fn () => collect($this->getJson("/api/orders/{$order->id}")->json('data.stages'))
        ->mapWithKeys(fn (array $stage) => [$stage['name'] => array_keys(array_filter($stage['can']))])->all();

    expect($this->actingAs(worker())->getJson("/api/orders/{$order->id}")->json('data.can'))
        ->toBe(['edit' => false, 'cancel' => false, 'restore' => false, 'upload' => false])
        ->and($can())->toBe([
            'Drawing' => [],
            'Cutting' => ['finish', 'delay'],
            'Sign lettering' => ['start', 'hold'],
            'Painting' => ['hold'],
            'Assembly' => ['hold'],
        ]);

    $this->actingAs(designer());
    expect(array_filter($can()))->toBe([]);

    $this->actingAs(manager());
    expect($can()['Drawing'])->toBe(['stepBack', 'correctDates'])
        ->and($can()['Painting'])->toBe(['hold']);
});
