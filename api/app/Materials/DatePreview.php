<?php

declare(strict_types=1);

namespace App\Materials;

use App\Orders\Forecast;
use App\Orders\Order;
use App\Orders\Stage;
use App\Scheduling\Day;
use App\Workshop\Workshop;

/**
 * Answers "what happens to the orders if this comes on that day?" and saves nothing.
 */
final readonly class DatePreview
{
    public function __construct(private Forecast $forecast, private MaterialNeeds $needs, private Workshop $workshop) {}

    /**
     * @param  list<int>  $materialIds
     * @return list<array<string, mixed>>
     */
    public function of(array $materialIds, ?Day $on): array
    {
        $stageIds = StageMaterial::query()->whereKey($materialIds)->pluck('stage_id');
        $orders = Order::query()->with(Order::DETAILS)
            ->whereIn('id', Stage::query()->whereKey($stageIds)->pluck('order_id'))
            ->whereNull('cancelled_at')->orderBy('id')->get();
        $this->forecast->load($orders);

        return array_values($orders->map(function (Order $order) use ($materialIds, $on): array {
            $before = $this->forecast->of($order)?->finish;

            // Only these copies in memory get the date. They are never saved.
            foreach ($order->stages as $stage) {
                foreach ($this->needs->of($stage) as $material) {
                    if (in_array($material->id, $materialIds, true)) {
                        $material->expected_on = $on;
                    }
                }
            }

            $after = $this->forecast->of($order)?->finish;

            return [
                'orderId' => $order->id,
                'number' => $order->number(),
                'dueDate' => $order->due_date->toString(),
                'finishBefore' => $before?->toString(),
                'finishAfter' => $after?->toString(),
                'lateDays' => $after === null ? 0 : $this->workshop->calendar()->daysLate($order->due_date, $after),
                'confirmed' => $this->forecast->isConfirmed($order),
            ];
        })->all());
    }
}
