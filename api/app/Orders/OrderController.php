<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Entry;
use App\Workshop\Workshop;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OrderController
{
    /** More orders than one workshop has open at once. Older finished orders are cut off. */
    private const int LIMIT = 200;

    public function __construct(private readonly OrderView $view, private readonly Forecast $forecast, private readonly Workshop $workshop) {}

    public function index(Request $request, #[CurrentUser] Person $person): JsonResponse
    {
        $request->validate(['state' => [Rule::enum(OrderState::class)]]);

        $orders = Order::query()->with(Order::DETAILS)->limit(self::LIMIT);

        match ($request->enum('state', OrderState::class) ?? OrderState::Active) {
            OrderState::Active => $orders->whereNull(['completed_at', 'cancelled_at'])->orderBy('due_date')->orderBy('id'),
            OrderState::Completed => $orders->whereNotNull('completed_at')->whereNull('cancelled_at')->latest('completed_at'),
            OrderState::Cancelled => $orders->whereNotNull('cancelled_at')->latest('cancelled_at'),
        };

        $found = $orders->get();
        $this->forecast->load($found);

        return new JsonResponse(['data' => $found->map(fn (Order $order) => $this->view->for($person, $order))]);
    }

    public function show(Order $order, #[CurrentUser] Person $person): JsonResponse
    {
        return $this->answer($order, $person);
    }

    public function store(Request $request, PlanWriter $plans, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('create', Order::class);

        return $this->answer($plans->create(Plan::from($request, $this->workshop), $person), $person, 201);
    }

    public function update(Request $request, Order $order, PlanWriter $plans, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('update', $order);
        $request->validate(['version' => ['required', 'integer', 'between:1,2147483647']]);

        return $this->answer($plans->update($order->id, $request->integer('version'), Plan::from($request, $this->workshop, $order), $person), $person);
    }

    public function cancel(Request $request, Order $order, ChangeOrder $change, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('cancel', $order);
        $request->validate(['version' => ['required', 'integer', 'between:1,2147483647'], 'reason' => ['required', 'string', 'max:500']]);
        $reason = $request->string('reason')->toString();

        return $this->answer($change->run($order->id, $person, $request->integer('version'), function (Order $order) use ($reason): Entry {
            if ($order->state() !== OrderState::Active) {
                throw ValidationException::withMessages(['order' => 'Only an active order can be cancelled.']);
            }

            $order->cancelled_at = now()->toImmutable();
            $order->cancel_reason = $reason;

            return new Entry(Action::OrderCancelled, reason: $reason);
        }), $person);
    }

    public function restore(Request $request, Order $order, ChangeOrder $change, #[CurrentUser] Person $person): JsonResponse
    {
        Gate::authorize('cancel', $order);
        $request->validate(['version' => ['required', 'integer', 'between:1,2147483647']]);

        return $this->answer($change->run($order->id, $person, $request->integer('version'), function (Order $order): Entry {
            if ($order->state() !== OrderState::Cancelled) {
                throw ValidationException::withMessages(['order' => 'The order is not cancelled.']);
            }

            $order->cancelled_at = null;
            $order->cancel_reason = null;

            return new Entry(Action::OrderRestored);
        }), $person);
    }

    private function answer(Order $order, Person $person, int $status = 200): JsonResponse
    {
        return new JsonResponse(['data' => $this->view->for($person, $order->load(Order::DETAILS))], $status);
    }
}
