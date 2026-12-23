<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

test('history tells who did what and when, newest first', function () {
    $order = createOrder();
    $this->travelTo('2026-03-03 09:30:00');
    $this->actingAs(designer())->postJson('/api/stages/'.stage($order, 'Drawing')->id.'/start', ['version' => 1])->assertOk();

    $entries = $this->getJson("/api/orders/{$order->id}/history")->assertOk()->json('data');

    expect(array_column($entries, 'action'))->toBe(['stage.started', 'order.created'])
        ->and($entries[0])->toMatchArray([
            'actor' => ['name' => 'Designer', 'role' => 'designer'],
            'stage' => 'Drawing',
            'orderVersion' => 2,
            'createdAt' => '2026-03-03T09:30:00Z',
        ]);
});

test('the database refuses to change or delete history', function (string $sql) {
    createOrder();

    expect(fn () => DB::statement($sql))->toThrow(QueryException::class, 'History cannot be changed or deleted');
})->with(["UPDATE history SET reason = 'nothing happened'", 'DELETE FROM history']);
