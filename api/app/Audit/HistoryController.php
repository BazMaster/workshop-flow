<?php

declare(strict_types=1);

namespace App\Audit;

use App\Access\Person;
use App\Orders\Order;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;

final class HistoryController
{
    public function __invoke(Order $order, HistoryView $view, #[CurrentUser] Person $person): JsonResponse
    {
        $entries = History::query()->with('person')->where('order_id', $order->id)->latest('id')->get();

        return new JsonResponse(['data' => $view->for($person, $entries)]);
    }
}
