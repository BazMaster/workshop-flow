<?php

declare(strict_types=1);

test('the second person sees a conflict and the first change stays', function () {
    $order = createOrder();
    $form = planOf($order);
    $this->putJson("/api/orders/{$order->id}", [...$form, 'title' => 'First'])->assertOk();

    $this->putJson("/api/orders/{$order->id}", [...$form, 'title' => 'Second'])
        ->assertConflict()
        ->assertJson([
            'code' => 'order_changed',
            'order' => ['title' => 'First', 'version' => 2],
            'changes' => [['action' => 'order.updated', 'orderVersion' => 2, 'changes' => [['field' => 'title', 'from' => 'Shop counter', 'to' => 'First']]]],
        ])
        ->assertJsonCount(1, 'changes');
    expect($order->fresh()->title)->toBe('First');
});

test('every action checks the version', function (string $method, string $url, array $body) {
    $order = createOrder();
    act($order, 'Drawing', 'start')->assertOk();
    $url = strtr($url, ['{order}' => $order->id, '{stage}' => stage($order, 'Drawing')->id]);
    $body = $body === ['plan'] ? planOf($order) : $body;

    $this->json($method, $url, [...$body, 'version' => 1])->assertConflict();
    $this->json($method, $url, array_diff_key($body, ['version' => 0]))->assertJsonValidationErrors('version');
    expect($order->fresh()->version)->toBe(2);
})->with([
    'plan' => ['PUT', '/api/orders/{order}', ['plan']],
    'cancel' => ['POST', '/api/orders/{order}/cancel', ['reason' => 'x']],
    'restore' => ['POST', '/api/orders/{order}/restore', []],
    'start' => ['POST', '/api/stages/{stage}/start', []],
    'finish' => ['POST', '/api/stages/{stage}/finish', []],
    'step back' => ['POST', '/api/stages/{stage}/step-back', ['reason' => 'x']],
    'delay' => ['PUT', '/api/stages/{stage}/delay', ['days' => 1, 'reason' => 'x']],
    'hold' => ['PUT', '/api/stages/{stage}/hold', ['until' => null]],
    'correct the dates' => ['PUT', '/api/stages/{stage}/dates', ['startedOn' => '2026-03-01', 'finishedOn' => null, 'reason' => 'x']],
]);
