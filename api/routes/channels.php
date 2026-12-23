<?php

declare(strict_types=1);

use App\Access\Person;
use App\Orders\Order;
use Illuminate\Support\Facades\Broadcast;

// Everybody who is signed in sees the board.
Broadcast::channel('board', fn (Person $person): bool => true);

// Who has the plan open. Only people who may change plans can join.
Broadcast::channel('orders.{order}.plan', fn (Person $person, Order $order): array|false => $person->can('update', $order)
    ? ['id' => $person->id, 'name' => $person->name]
    : false);
