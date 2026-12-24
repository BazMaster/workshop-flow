<?php

declare(strict_types=1);

use App\Access\Person;
use App\Orders\Order;
use Illuminate\Support\Facades\Broadcast;

// Everybody who is signed in sees the board.
Broadcast::channel('board', fn (Person $person): bool => true);

// Who has the plan open. Only people who may change plans can join.
Broadcast::channel('orders.{order}.plan', function (Person $person, string $order): array|false {
    $found = preg_match('/\A\d{1,18}\z/', $order) === 1 ? Order::query()->find((int) $order) : null;

    return $found !== null && $person->can('update', $found) ? ['id' => $person->id, 'name' => $person->name] : false;
});
