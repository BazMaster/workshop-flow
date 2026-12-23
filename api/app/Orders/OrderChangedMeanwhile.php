<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\History;
use App\Audit\HistoryView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Somebody else changed the order after the version that the person was looking at. Nothing was saved.
 */
final class OrderChangedMeanwhile extends RuntimeException
{
    public function __construct(private readonly int $orderId, private readonly int $seenVersion)
    {
        parent::__construct('Somebody changed this order while you were looking at it. Your change was not saved.');
    }

    public function render(Request $request): JsonResponse
    {
        /** @var Person $person */
        $person = $request->user();
        $order = Order::query()->with(Order::DETAILS)->findOrFail($this->orderId);
        $entries = History::query()
            ->with('person')
            ->where('order_id', $order->id)
            ->where('order_version', '>', $this->seenVersion)
            ->latest('id')
            ->get();

        return new JsonResponse([
            'code' => 'order_changed',
            'message' => $this->getMessage(),
            'order' => app(OrderView::class)->for($person, $order),
            'changes' => app(HistoryView::class)->for($person, $entries),
        ], 409);
    }
}
