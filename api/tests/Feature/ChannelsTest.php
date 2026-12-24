<?php

declare(strict_types=1);

use App\Access\Role;
use App\Orders\OrderChanged;
use Illuminate\Broadcasting\BroadcastException;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;

function joinChannel(string $channel): TestResponse
{
    return test()->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => $channel]);
}

test('everybody who is signed in can listen to the board', function (Role $role) {
    $this->actingAs(person($role));

    joinChannel('private-board')->assertOk()->assertJsonStructure(['auth']);
})->with(Role::cases());

test('a guest cannot join any channel', function (string $channel) {
    $order = createOrder();
    auth()->forgetGuards();

    joinChannel(str_replace('{id}', (string) $order->id, $channel))->assertUnauthorized();
})->with(['private-board', 'presence-orders.{id}.plan']);

test('only managers can join the channel of an open plan', function (Role $role, bool $allowed) {
    $channel = 'presence-orders.'.createOrder()->id.'.plan';
    $this->actingAs(person($role));

    $answer = joinChannel($channel);

    if ($allowed) {
        expect($answer->assertOk()->json('channel_data'))->toContain('Manager')->not->toContain('@');
    } else {
        $answer->assertForbidden();
    }
})->with([[Role::Manager, true], [Role::Designer, false], [Role::Worker, false]]);

test('unknown channels and orders are refused', function (string $channel) {
    $this->actingAs(manager());

    expect(joinChannel($channel)->status())->toBeIn([403, 404]);
})->with(['private-orders.1', 'presence-orders.999.plan', 'private-people']);

test('a message carries only the id and the version', function () {
    $order = createOrder();

    Event::assertDispatched(OrderChanged::class, fn (OrderChanged $event) => $event->broadcastWith() === ['id' => $order->id, 'version' => 1]
        && $event->broadcastOn()->name === 'private-board'
        && $event->broadcastAs() === 'order.changed');
});

test('a message waits for the save and cannot break it', function () {
    expect(OrderChanged::class)->toImplement(ShouldDispatchAfterCommit::class)->toImplement(ShouldRescue::class);
});

test('saving works when the WebSocket server is down', function () {
    // The real event, sent to a port where nobody listens.
    Event::swap(Event::getFacadeRoot()->dispatcher);
    Exceptions::fake();
    config(['broadcasting.connections.reverb.options.host' => '127.0.0.1', 'broadcasting.connections.reverb.options.port' => 9]);

    $this->actingAs(manager())->postJson('/api/orders', planInput())->assertCreated();

    // It really tried: the failure is in the log.
    Exceptions::assertReported(BroadcastException::class);
});

test('a malformed request for a channel is refused', function () {
    $this->actingAs(manager());

    foreach ([null, '', 'x', []] as $socketId) {
        $this->postJson('/api/broadcasting/auth', ['socket_id' => $socketId, 'channel_name' => 'private-board'])->assertUnprocessable();
    }
    joinChannel('presence-orders.abc.plan')->assertForbidden();
    joinChannel('presence-orders.99999999999999999999.plan')->assertForbidden();
});
