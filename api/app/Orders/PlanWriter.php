<?php

declare(strict_types=1);

namespace App\Orders;

use App\Access\Person;
use App\Audit\Action;
use App\Audit\Change;
use App\Audit\Entry;
use App\Audit\History;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the order form: a new order or a changed plan.
 */
final readonly class PlanWriter
{
    public function __construct(private ChangeOrder $changeOrder, private Forecast $forecast) {}

    public function create(Plan $plan, Person $person): Order
    {
        return DB::transaction(function () use ($plan, $person): Order {
            $order = new Order;
            $this->writeFields($order, $plan);
            $order->save();
            $this->writeStages($order, $plan);

            History::write($order, $person, new Entry(Action::OrderCreated), null, $this->forecast->of($order)?->finish);
            OrderChanged::dispatch($order->id, $order->version);

            return $order;
        });
    }

    public function update(int $orderId, int $seenVersion, Plan $plan, Person $person): Order
    {
        return $this->changeOrder->run($orderId, $person, $seenVersion, function (Order $order) use ($plan): ?Entry {
            if ($order->state() === OrderState::Cancelled) {
                throw ValidationException::withMessages(['order' => 'The order is cancelled. Restore it first.']);
            }

            $before = $this->snapshot($order);
            $this->writeFields($order, $plan);
            $order->save();
            $this->writeStages($order, $plan);
            $changes = $this->difference($before, $this->snapshot($order));

            return $changes === [] ? null : new Entry(Action::OrderUpdated, changes: $changes);
        });
    }

    private function writeFields(Order $order, Plan $plan): void
    {
        $order->fill([
            'title' => $plan->title,
            'customer' => $plan->customer,
            'customer_contact' => $plan->customerContact,
            'internal_note' => $plan->internalNote,
            'start_date' => $plan->startDate,
            'due_date' => $plan->dueDate,
        ]);
    }

    private function writeStages(Order $order, Plan $plan): void
    {
        $order->load('stages.dependencies');
        $existing = $order->stages->keyBy(fn (Stage $stage) => (string) $stage->id);

        /** @var array<string, Stage> $saved */
        $saved = [];

        foreach ($plan->stages as $index => $planned) {
            $stage = $existing->get($planned->key) ?? new Stage;

            if (! $stage->exists && ctype_digit($planned->key)) {
                throw ValidationException::withMessages(["stages.{$index}.key" => 'This stage does not belong to the order.']);
            }

            $this->checkLocks($stage, $planned, $index);

            $stage->fill([
                'position' => $index,
                'name' => $planned->name,
                'team' => $planned->team,
                'duration_days' => $planned->durationDays,
                'not_before' => $planned->notBefore,
            ]);
            $order->stages()->save($stage);
            $saved[$planned->key] = $stage;
        }

        foreach ($existing->diffKeys($saved) as $removed) {
            if ($removed->status() !== StageStatus::ToDo) {
                throw ValidationException::withMessages(['stages' => "{$removed->name} has already started and cannot be removed."]);
            }

            $removed->delete();
        }

        foreach ($plan->stages as $planned) {
            $saved[$planned->key]->dependencies()->sync(array_map(fn (string $key) => $saved[$key]->id, $planned->dependsOn));
        }

        $order->load('stages.dependencies');
        $this->saveBaselines($order);
    }

    /** Work that has started really happened, so the plan must not change it afterwards. */
    private function checkLocks(Stage $stage, PlanStage $planned, int $index): void
    {
        if ($stage->status() === StageStatus::ToDo) {
            return;
        }

        $dependsOn = $stage->dependencies->map(fn (Stage $dependency) => (string) $dependency->id)->all();
        $same = $stage->name === $planned->name
            && $stage->team === $planned->team
            && $stage->not_before?->toString() === $planned->notBefore?->toString()
            && array_diff($dependsOn, $planned->dependsOn) === []
            && array_diff($planned->dependsOn, $dependsOn) === [];

        if ($stage->status() === StageStatus::Done && (! $same || $stage->duration_days !== $planned->durationDays)) {
            throw ValidationException::withMessages(["stages.{$index}.name" => "{$stage->name} is done and cannot be changed."]);
        }

        if (! $same) {
            throw ValidationException::withMessages(["stages.{$index}.name" => "{$stage->name} is in progress. Only its number of days can be changed."]);
        }
    }

    /** The baseline is written once, when the stage is added. */
    private function saveBaselines(Order $order): void
    {
        $schedule = $this->forecast->of($order);

        foreach ($order->stages as $stage) {
            if ($stage->baseline_finish === null && $schedule !== null) {
                $stage->baseline_start = $schedule->stages[$stage->id]->start;
                $stage->baseline_finish = $schedule->stages[$stage->id]->finish;
                $stage->save();
            }
        }
    }

    /**
     * The values that history compares, by "stage id" (0 is the order itself) and field.
     *
     * @return array<int, array{name: string|null, fields: array<string, string|int|null>}>
     */
    private function snapshot(Order $order): array
    {
        $snapshot = [0 => ['name' => null, 'fields' => [
            'title' => $order->title,
            'customer' => $order->customer,
            'customerContact' => $order->customer_contact,
            'internalNote' => $order->internal_note,
            'startDate' => $order->start_date->toString(),
            'dueDate' => $order->due_date->toString(),
            'stageOrder' => $order->stages->map(fn (Stage $stage) => $stage->name)->implode(', '),
        ]]];

        foreach ($order->stages as $stage) {
            $snapshot[$stage->id] = ['name' => $stage->name, 'fields' => [
                'name' => $stage->name,
                'team' => $stage->team->value,
                'durationDays' => $stage->duration_days,
                'notBefore' => $stage->not_before?->toString(),
                'dependsOn' => $stage->dependencies->sortBy('position')->map(fn (Stage $other) => $other->name)->implode(', ') ?: null,
            ]];
        }

        return $snapshot;
    }

    /**
     * @param  array<int, array{name: string|null, fields: array<string, string|int|null>}>  $before
     * @param  array<int, array{name: string|null, fields: array<string, string|int|null>}>  $after
     * @return list<Change>
     */
    private function difference(array $before, array $after): array
    {
        $changes = [];
        $sameStages = array_diff_key($before, $after) === [] && array_diff_key($after, $before) === [];

        foreach (array_diff_key($before, $after) as $removed) {
            $changes[] = new Change('stage', $removed['name'], $removed['name'], null);
        }

        foreach ($after as $id => ['name' => $name, 'fields' => $fields]) {
            if (! isset($before[$id])) {
                $changes[] = new Change('stage', $name, null, $name);

                continue;
            }

            foreach ($fields as $field => $value) {
                // Adding, removing or renaming a stage changes this list too. Only a real move is news.
                if ($field === 'stageOrder' && (! $sameStages || array_keys($before) === array_keys($after))) {
                    continue;
                }

                if ($before[$id]['fields'][$field] !== $value) {
                    $changes[] = new Change($field, $before[$id]['name'], $before[$id]['fields'][$field], $value);
                }
            }
        }

        return $changes;
    }
}
